<?php

declare(strict_types=1);

namespace Teams;

use Illuminate\Http\JsonResponse;

trait Answers
{
    /** A refusal becomes an answer the page can read: a word for the page and a sentence for the person. */
    private function say(callable $work): JsonResponse
    {
        try {
            return new JsonResponse($work());
        } catch (Refused $no) {
            return new JsonResponse(['word' => $no->word, 'message' => $no->getMessage()], 409);
        }
    }

    private function done(callable $work): JsonResponse
    {
        return $this->say(function () use ($work): array {
            $work();

            return ['done' => true];
        });
    }
}
