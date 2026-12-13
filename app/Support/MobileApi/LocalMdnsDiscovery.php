<?php

namespace App\Support\MobileApi;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class LocalMdnsDiscovery
{
    private static mixed $process = null;

    public static function register(): void
    {
        Event::listen(CommandStarting::class, [self::class, 'onCommandStarting']);
        Event::listen(CommandFinished::class, [self::class, 'onCommandFinished']);
    }

    public static function onCommandStarting(CommandStarting $event): void
    {
        if (
            PHP_OS_FAMILY !== 'Windows'
            || app()->environment() !== 'local'
            || env('SFCHR_MDNS_ENABLED', true) === false
            || $event->command !== 'serve'
            || self::$process !== null
        ) {
            return;
        }

        $host = (string) $event->input->getOption('host');
        if (! in_array($host, ['0.0.0.0', '::'], true)) {
            return;
        }

        $port = self::port($event->input);
        $script = base_path('tool/advertise_sfchr.ps1');
        $powershell = self::powershellPath();

        if (! is_file($script) || ! is_file($powershell) || ! function_exists('proc_open')) {
            self::warn($event->output, 'LAN discovery could not start; the advertiser or PowerShell is unavailable.');

            return;
        }

        $logPath = storage_path('logs/sfchr-mdns.log');
        $command = [
            $powershell,
            '-NoLogo',
            '-NoProfile',
            '-NonInteractive',
            '-ExecutionPolicy',
            'Bypass',
            '-File',
            $script,
            '-Port',
            (string) $port,
            '-ParentPid',
            (string) getmypid(),
        ];
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $logPath, 'a'],
            2 => ['file', $logPath, 'a'],
        ];
        $pipes = [];

        try {
            self::$process = proc_open($command, $descriptors, $pipes, base_path(), null, ['bypass_shell' => true]);
            if (isset($pipes[0]) && is_resource($pipes[0])) {
                fclose($pipes[0]);
            }

            if (! is_resource(self::$process)) {
                self::$process = null;
                self::warn($event->output, 'LAN discovery could not start; see storage/logs/sfchr-mdns.log.');

                return;
            }

            register_shutdown_function([self::class, 'stop']);

            usleep(300_000);
            $status = proc_get_status(self::$process);
            if (! $status['running']) {
                self::stop();
                self::warn($event->output, 'LAN discovery did not start; see storage/logs/sfchr-mdns.log.');

                return;
            }

            $event->output->writeln("<info>SFCHR LAN discovery is advertising this server on port {$port}.</info>");
        } catch (\Throwable $exception) {
            self::stop();
            Log::warning('Could not start the local SFCHR mDNS advertiser.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
            self::warn($event->output, 'LAN discovery could not start; see the Laravel log for details.');
        }
    }

    public static function onCommandFinished(CommandFinished $event): void
    {
        if ($event->command === 'serve') {
            self::stop();
        }
    }

    public static function stop(): void
    {
        if (! is_resource(self::$process)) {
            self::$process = null;

            return;
        }

        try {
            $status = proc_get_status(self::$process);
            if ($status['running']) {
                proc_terminate(self::$process);
            }
            proc_close(self::$process);
        } catch (\Throwable $exception) {
            Log::debug('Could not stop the local SFCHR mDNS advertiser cleanly.', [
                'exception' => $exception::class,
            ]);
        } finally {
            self::$process = null;
        }
    }

    private static function port(InputInterface $input): int
    {
        $port = $input->getOption('port');
        if (is_numeric($port) && (int) $port >= 1 && (int) $port <= 65535) {
            return (int) $port;
        }

        $host = (string) $input->getOption('host');
        if (preg_match('/:(\d+)$/', $host, $matches) === 1) {
            $hostPort = (int) $matches[1];
            if ($hostPort >= 1 && $hostPort <= 65535) {
                return $hostPort;
            }
        }

        return 8000;
    }

    private static function powershellPath(): string
    {
        $systemRoot = getenv('SystemRoot') ?: 'C:\\Windows';

        return $systemRoot.'\\System32\\WindowsPowerShell\\v1.0\\powershell.exe';
    }

    private static function warn(OutputInterface $output, string $message): void
    {
        $output->writeln('<comment>'.$message.'</comment>');
        Log::warning($message);
    }
}
