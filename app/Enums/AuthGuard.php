<?php

namespace App\Enums;

/**
 * Authentication guards. Each guard is bound to its own provider/table so
 * admin and frontend-user authentication are fully independent.
 */
enum AuthGuard: string
{
    case Admin = 'admin';
    case User = 'user';
}
