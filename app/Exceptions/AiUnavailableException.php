<?php

namespace App\Exceptions;

use Exception;

class AiUnavailableException extends Exception
{
    // this is what the user sees, the real reason stays in getMessage()
    public function friendlyMessage(): string
    {
        return 'The AI is busy right now. Your details are saved, please try again in a minute.';
    }
}