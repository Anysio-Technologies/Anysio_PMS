<?php

namespace App\Chatbot;

use Anysio\Chatbot\Models\Chunk;
use Anysio\Chatbot\Models\Document;
use Anysio\Chatbot\Services\DatabaseVectorStore;

/** Like the package's store, but a search may cover several systems: "pms:staff,pms:management". */
class BookScopedVectorStore extends DatabaseVectorStore
{
    public function search(string $system, array $vector, int $limit, float $minScore = 0.0): array
    {
        $query = self::normalize($vector);
        $results = [];
        $chunks = (new Chunk)->getTable();

        Chunk::query()
            ->join((new Document)->getTable().' as d', 'd.id', '=', 'document_id')
            ->whereIn('d.system', explode(',', $system))
            ->select($chunks.'.*', 'd.source', 'd.title')
            ->lazyById(500, $chunks.'.id', 'id')
            ->each(function (Chunk $chunk) use ($query, $minScore, &$results) {
                $score = self::dot($query, $chunk->embedding);
                if ($score >= $minScore) {
                    $results[] = ['content' => $chunk->content, 'source' => $chunk->source, 'title' => $chunk->title, 'score' => $score];
                }
            });

        usort($results, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($results, 0, $limit);
    }
}
