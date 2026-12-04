<?php

namespace App\Enums;

enum UserRole: string
{
    case Administrator = 'ADMINISTRADOR';
    case Seller = 'VENDEDOR';
}
