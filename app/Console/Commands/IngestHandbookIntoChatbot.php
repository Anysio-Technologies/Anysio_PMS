<?php

namespace App\Console\Commands;

use Anysio\Chatbot\KnowledgeBase;
use Anysio\Chatbot\Models\Document;
use App\Chatbot\HandbookChatbot;
use App\Enums\HandbookBook;
use App\Models\HandbookChapter;
use Illuminate\Console\Command;

/** Puts every published handbook chapter into the chatbot, one system per book, and drops the rest. */
class IngestHandbookIntoChatbot extends Command
{
    protected $signature = 'chatbot:ingest-handbook';

    protected $description = 'Sync published handbook chapters into the chatbot knowledge base';

    public function handle(KnowledgeBase $knowledge): int
    {
        $kept = [];

        foreach (HandbookChapter::published()->orderBy('book')->orderBy('sort_order')->get() as $chapter) {
            $system = HandbookChatbot::systemOf($chapter->book);
            $source = 'handbook:'.$chapter->key();
            $title = $chapter->book->label().' › '.$chapter->title;
            $text = "# {$chapter->title}\n\n".trim((string) $chapter->summary)."\n\n".$chapter->body;

            $chunks = $knowledge->add($source, $title, $text, ['chapter_id' => $chapter->id, 'routes' => $chapter->routes], $system);
            $kept[$system][] = $source;
            $this->line("{$system}  {$source}: {$chunks} chunks");
        }

        foreach (HandbookBook::cases() as $book) {
            $system = HandbookChatbot::systemOf($book);
            Document::where('system', $system)->whereNotIn('source', $kept[$system] ?? [])->pluck('source')
                ->each(fn ($source) => $knowledge->forget($source, $system) && $this->line("removed {$system}  {$source}"));
        }

        $this->info(collect($kept)->flatten()->count().' chapters synced.');

        return self::SUCCESS;
    }
}
