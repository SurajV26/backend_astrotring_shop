<?php

namespace App\Services;

use RuntimeException;

class OrderCancellationException extends RuntimeException
{
    public const STATUS_CONFLICT = 1;
}
