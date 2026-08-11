<?php

namespace App\Services\DTR;

use DateTimeImmutable;

class DtrMachineLogParser
{
    /**
     * Machine devices may emit an OUT and an IN at the same minute (most
     * commonly at lunch). The punch type is therefore part of the identity.
     *
     * @param array{emid:mixed,ddate:mixed,dtime:mixed,dtype:mixed} $record
     */
    public function identityKey(array $record): string
    {
        return implode('|', [
            trim((string) ($record['emid'] ?? '')),
            trim((string) ($record['ddate'] ?? '')),
            trim((string) ($record['dtime'] ?? '')),
            (string) ((int) ($record['dtype'] ?? -1)),
        ]);
    }

    /**
     * Parse the bracket format produced by the biometric device and the
     * comma/tab/semicolon-delimited format used by older exports.
     *
     * @return array{emid:string,ddate:string,dtime:string,dno:int,dtype:int}|null
     */
    public function parseLine(string $line): ?array
    {
        $line = trim($this->stripBom($line));
        if ($line === '') {
            return null;
        }

        preg_match_all('/\[([^\]]*)\]/', $line, $matches);
        if (count($matches[1] ?? []) >= 4) {
            $fields = array_map(fn ($value) => trim((string) $value), $matches[1]);

            return $this->makeRecord($fields[0], $fields[1], $fields[2], 0, $fields[3], true);
        }

        $delimiter = $this->detectDelimiter($line);
        if ($delimiter === null) {
            return null;
        }

        $fields = array_map(fn ($value) => trim((string) $value), str_getcsv($line, $delimiter));
        if (count($fields) < 4) {
            return null;
        }

        // Legacy CSV layout: employee ID, date/time, device number, IN/OUT type.
        return $this->makeRecord($fields[0], $fields[1], null, $fields[2], $fields[3], false);
    }

    public function normalizeEmployeeIdKey(string $value): string
    {
        $value = trim($this->stripBom($value), " \t\n\r\0\x0B\"'");

        // Machines commonly zero-pad numeric IDs while HRMIS stores the same ID
        // without padding. Keep non-numeric IDs unchanged.
        if (preg_match('/^\d+$/', $value) === 1) {
            return ltrim($value, '0') ?: '0';
        }

        return strtoupper($value);
    }

    private function makeRecord(
        string $employeeId,
        string $dateValue,
        ?string $timeValue,
        string|int $deviceNumber,
        string|int $punchType,
        bool $compactDate
    ): ?array {
        $employeeId = trim($employeeId, " \t\n\r\0\x0B\"'");
        if ($employeeId === '') {
            return null;
        }

        $dateTime = $this->parseDateTime($dateValue, $timeValue, $compactDate);
        $type = $this->parsePunchType($punchType);
        if ($dateTime === null || $type === null) {
            return null;
        }

        $deviceNumber = trim((string) $deviceNumber);

        return [
            'emid' => $employeeId,
            'ddate' => $dateTime->format('Y-m-d'),
            'dtime' => $dateTime->format('H:i:s'),
            'dno' => preg_match('/^-?\d+$/', $deviceNumber) === 1 ? (int) $deviceNumber : 0,
            'dtype' => $type,
        ];
    }

    private function parseDateTime(string $dateValue, ?string $timeValue, bool $compactDate): ?DateTimeImmutable
    {
        $dateValue = trim($dateValue, " \t\n\r\0\x0B\"'");
        $timeValue = $timeValue === null ? null : trim($timeValue, " \t\n\r\0\x0B\"'");
        $value = trim($dateValue.' '.($timeValue ?? ''));

        $formats = $compactDate
            ? ['!mdY Hi', '!mdY His', '!Ymd Hi', '!Ymd His', '!m/d/Y H:i', '!m/d/Y H:i:s', '!Y-m-d H:i', '!Y-m-d H:i:s']
            : ['!Y-m-d H:i:s', '!Y-m-d H:i', '!m/d/Y H:i:s', '!m/d/Y H:i', '!n/j/Y g:i:s A', '!n/j/Y g:i A', '!mdY Hi', '!mdY His'];

        foreach ($formats as $format) {
            $parsed = DateTimeImmutable::createFromFormat($format, $value);
            $errors = DateTimeImmutable::getLastErrors();
            if ($parsed !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $parsed;
            }
        }

        return null;
    }

    private function parsePunchType(string|int $value): ?int
    {
        $value = strtoupper(trim((string) $value, " \t\n\r\0\x0B\"'"));

        return match ($value) {
            '1', 'I', 'IN', 'CHECK IN', 'CHECK-IN' => 1,
            '0', 'O', 'OUT', 'CHECK OUT', 'CHECK-OUT' => 0,
            default => null,
        };
    }

    private function detectDelimiter(string $line): ?string
    {
        foreach ([',', "\t", ';'] as $delimiter) {
            if (substr_count($line, $delimiter) >= 3) {
                return $delimiter;
            }
        }

        return null;
    }

    private function stripBom(string $value): string
    {
        return preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
    }
}
