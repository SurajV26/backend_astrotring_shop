<?php

namespace App\Services;

use RuntimeException;

class DtdcException extends RuntimeException
{
    public const BOOKING_REJECTED = 1;
}
