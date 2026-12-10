<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail;

use RuntimeException;

final class MailReaderUnavailable extends RuntimeException
{
    public function __construct(string $extension)
    {
        parent::__construct(match ($extension) {
            'dom' => 'El lector de correo requiere la extensión DOM de PHP.',
            'mbstring' => 'El lector de correo requiere la extensión mbstring de PHP.',
            'mailparse' => 'El lector de correo requiere la extensión mailparse de PHP.',
            default => 'El lector de correo no está disponible.',
        }, 503);
    }
}
