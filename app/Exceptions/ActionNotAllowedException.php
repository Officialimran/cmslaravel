<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Thrown when an action is blocked by a business rule (for example an admin
 * trying to delete their own account or modify a Super Admin) rather than
 * by a missing permission. Rendered as a 403 JSON response.
 */
class ActionNotAllowedException extends AccessDeniedHttpException
{
    //
}
