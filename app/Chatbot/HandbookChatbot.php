<?php

namespace App\Chatbot;

use Anysio\Chatbot\Chatbot;
use App\Enums\HandbookBook;
use App\Services\HandbookService;

/**
 * Answers only from the handbook books the signed-in user may read
 * (HandbookService::booksFor), so a tenant never gets staff or management chapters.
 */
class HandbookChatbot extends Chatbot
{
    public function ask(string $question, array $history = [], ?string $system = null, int|string|null $userId = null, array $context = []): array
    {
        $system ??= self::systemFor(auth()->user());

        return parent::ask($question, $history, $system, $userId, $context);
    }

    /** "pms:staff,pms:management"; "pms:none" when the user may read no book. */
    public static function systemFor($user): string
    {
        $books = app(HandbookService::class)->booksFor($user);

        return $books === []
            ? self::prefix().'none'
            : implode(',', array_map(fn (HandbookBook $book) => self::systemOf($book), $books));
    }

    public static function systemOf(HandbookBook $book): string
    {
        return self::prefix().$book->value;
    }

    private static function prefix(): string
    {
        return config('chatbot.system').':';
    }
}
