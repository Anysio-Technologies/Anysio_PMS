<?php

namespace App\Services\SmartScan;

use Anthropic\Client;
use Composer\CaBundle\CaBundle;
use GuzzleHttp\Client as Guzzle;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads a payment receipt (bank transfer, e-wallet or DuitNow screenshot, or a PDF) with the Claude API.
 * Copied from Anysio Hub's Smart Receipt. It only reads: ReceiptCheck compares the result with the invoice, and a
 * person always records the payment.
 */
class ReceiptReader
{
    private const PROMPT = <<<'TEXT'
This is a payment receipt that a customer uploaded: a bank transfer, e-wallet or DuitNow screenshot, or a PDF.
Copy what is printed. Do not correct, fill in or translate anything. Where a value can't be read, write [?] in its
place; never guess. Leave a field empty if the receipt doesn't show it.

- amount: the amount transferred, as printed, with its currency, such as "RM 1,250.00".
- date: the date of the transfer, as printed, such as "14/12/2026" or "15 Dec 2026".
- status: the status word as printed, such as "Successful", "Berjaya", "成功", "Pending" or "Unsuccessful". If no status word
  is printed but a status code is, copy its label and code, such as "DuitNow Status Code U000". Never describe an icon.
- reference: the number the bank or app gave this transaction, labelled for example Transaction No., Transaction
  ID, Reference No., No. Rujukan, 交易号, 交易编号 or 参考编号.
- wallet_reference: an e-wallet's own long reference, labelled for example Wallet Reference or 钱包参考号. It never
  goes in reference. Empty if there is none.
- payee: who received the money, as printed.
- payer: who sent the money, as printed.
- bank: the bank or app that made the receipt, as printed.
- is_payment_receipt: false if the picture is not a payment receipt at all.
- confidence: "low" if a character in amount, date or reference could be read another way. Otherwise "high".
TEXT;

    private const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'amount' => ['type' => 'string'],
            'date' => ['type' => 'string'],
            'status' => ['type' => 'string'],
            'reference' => ['type' => 'string'],
            'wallet_reference' => ['type' => 'string'],
            'payee' => ['type' => 'string'],
            'payer' => ['type' => 'string'],
            'bank' => ['type' => 'string'],
            'is_payment_receipt' => ['type' => 'boolean'],
            'confidence' => ['type' => 'string', 'enum' => ['high', 'low']],
        ],
        'required' => ['amount', 'date', 'status', 'reference', 'wallet_reference', 'payee', 'payer', 'bank', 'is_payment_receipt', 'confidence'],
        'additionalProperties' => false,
    ];

    private const TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];

    /** Whether reading is set up at all. Without a key the payment form works as before. */
    public function enabled(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    /**
     * What the receipt shows, as printed, plus the same values made comparable (ReceiptValues), or null when it
     * could not be read. Never throws: a failed reading must not stop a customer from paying.
     */
    public function read(string $contents, string $extension): ?array
    {
        $type = self::TYPES[strtolower($extension)] ?? null;
        if (! $this->enabled() || $type === null) {
            return null;
        }

        try {
            $message = $this->client()->messages->create(
                model: config('services.anthropic.receipt_model', 'claude-haiku-5-5'),
                maxTokens: 4000,
                messages: [['role' => 'user', 'content' => [
                    ['type' => $type === 'application/pdf' ? 'document' : 'image', 'source' => [
                        'type' => 'base64', 'media_type' => $type, 'data' => base64_encode($contents),
                    ]],
                    ['type' => 'text', 'text' => self::PROMPT],
                ]]],
                outputConfig: ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => self::SCHEMA]],
            );
        } catch (Throwable $e) {
            Log::warning('Receipt could not be read', ['error' => $e->getMessage()]);

            return null;
        }

        // Only a normal end gives a whole answer: max_tokens cuts it off and refusal gives none.
        if ($message->stopReason !== 'end_turn') {
            Log::warning('Receipt reading ended early', ['stop_reason' => $message->stopReason]);

            return null;
        }
        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }
        $printed = json_decode($text, true);
        if (! is_array($printed)) {
            return null;
        }

        return [
            'printed' => $printed,
            'amount_sen' => ReceiptValues::sen($printed['amount']),
            'date' => ReceiptValues::isoDate($printed['date']),
            'successful' => ReceiptValues::successful($printed['status']),
            'reference' => ReceiptValues::plainReference($printed['reference']),
            'model' => config('services.anthropic.receipt_model', 'claude-haiku-5-5'),
            'input_tokens' => $message->usage->inputTokens,
            'output_tokens' => $message->usage->outputTokens,
        ];
    }

    private function client(): Client
    {
        return new Client(apiKey: config('services.anthropic.key'), requestOptions: [
            'transporter' => new Guzzle(['timeout' => 60.0, 'verify' => CaBundle::getSystemCaRootBundlePath()]),
            'maxRetries' => 1,
        ]);
    }
}
