<?php

declare(strict_types=1);

namespace App\Services;

interface PdfRenderer
{
    public function render(string $html): string;
}
