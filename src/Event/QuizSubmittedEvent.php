<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\QuizAttempt;
use Symfony\Contracts\EventDispatcher\Event;

class QuizSubmittedEvent extends Event
{
    public function __construct(private readonly QuizAttempt $attempt)
    {
    }

    public function getAttempt(): QuizAttempt
    {
        return $this->attempt;
    }
}
