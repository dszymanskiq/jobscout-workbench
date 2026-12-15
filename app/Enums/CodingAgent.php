<?php

namespace App\Enums;

enum CodingAgent: string
{
    case Codex = 'codex';
    case Hermes = 'hermes';
    case OpenCode = 'opencode';

    public function supportsProfile(): bool
    {
        return $this !== self::OpenCode;
    }
}
