<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Member = 'member';

    public function label(): string
    {
        return __(ucfirst($this->value));
    }
}
