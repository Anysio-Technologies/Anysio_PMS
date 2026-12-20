<?php

namespace App\Chatbot;

use Anysio\Chatbot\KnowledgeBase;
use Anysio\Chatbot\Models\Document;
use App\Enums\HandbookBook;
use App\Models\HandbookChapter;

/**
 * Keeps the chatbot's knowledge base in step with the handbook: a published chapter is stored in
 * its book's system with a link to its page (so the chatbot's citations open it); a chapter that is
 * unpublished, deleted or moved to another book is removed from the books it no longer belongs to.
 * Saving a chapter syncs it after the response (AppServiceProvider); chatbot:ingest-handbook syncs all.
 */
class HandbookChatbotSync
{
    public function __construct(private KnowledgeBase $knowledge) {}

    public static function source(HandbookChapter $chapter): string
    {
        return 'handbook:'.$chapter->key();
    }

    /** Stores a published chapter (replacing its old version); returns the number of chunks. */
    public function put(HandbookChapter $chapter): int
    {
        $system = HandbookChatbot::systemOf($chapter->book);
        $text = "# {$chapter->title}\n\n".trim((string) $chapter->summary)."\n\n".$chapter->body;

        return $this->knowledge->add(self::source($chapter), $chapter->book->label().' › '.$chapter->title, $text, [
            'chapter_id' => $chapter->id,
            'routes' => $chapter->routes,
            // A path, not a full URL: it works on every address the system is reached at.
            'url' => route('handbook.show', [$chapter->book->value, $chapter->slug], false),
        ], $system);
    }

    /**
     * Puts a published chapter in its book, and removes every other copy of it: in other books,
     * under an old slug, or all of them when it is unpublished or deleted.
     */
    public function sync(HandbookChapter $chapter): void
    {
        $keep = $chapter->isPublished() && ! $chapter->trashed()
            ? [HandbookChatbot::systemOf($chapter->book), self::source($chapter)]
            : null;
        $systems = array_map(fn (HandbookBook $book) => HandbookChatbot::systemOf($book), HandbookBook::cases());

        Document::whereIn('system', $systems)->where('source', 'like', 'handbook:%')->get(['system', 'source', 'metadata'])
            ->filter(fn (Document $document) => (string) ($document->metadata['chapter_id'] ?? '') === (string) $chapter->id)
            ->reject(fn (Document $document) => $keep === [$document->system, $document->source])
            ->each(fn (Document $document) => $this->knowledge->forget($document->source, $document->system));

        if ($keep) {
            $this->put($chapter);
        }
    }
}
