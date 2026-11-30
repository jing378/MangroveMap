<?php

namespace App\Exceptions;

use Exception;

/**
 * The owner pressed "Stop processing" (App\Support\ProcessingStop); the job cleans up like after a failure.
 * Not a RuntimeException on purpose: the model fallbacks (Roboflow → U-Net, YOLO) catch those and would
 * carry on with the next model instead of stopping.
 */
class ProcessingStopped extends Exception
{
    public const MESSAGE = 'Stopped by you.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
