<?php

namespace App\Services\SmartScan;

use Anthropic\Client;
use Composer\CaBundle\CaBundle;
use GuzzleHttp\Client as Guzzle;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads a Malaysian SSM certificate (company or business registration, a photo or the PDF from SSM) with the Claude
 * API, so the Company Information form can be filled from it. It only reads: the user checks the fields and saves.
 */
class SsmCertificateReader
{
    private const PROMPT = <<<'TEXT'
This is a Malaysian SSM (Suruhanjaya Syarikat Malaysia) document that a user uploaded to fill in their company details:
for example a Notice of Registration (Companies Act 2016, Section 15 or 17), a Certificate of Incorporation (Form 9),
a business registration certificate (Form D), an LLP certificate or an SSM company/business profile.
Copy what is printed. Do not correct, fill in or translate anything. Where a character can't be read, write [?] in its
place; never guess. Leave a field empty if the document doesn't show it.

- company_name: the registered company or business name, as printed, such as "ANYSIO TECHNOLOGIES SDN. BHD.".
- registration_number: the registration number exactly as printed, with any number in brackets, such as
  "202001012345 (1234567-A)", "202203123456 (JM0912345-X)" or "1234567-A".
- address: the registered address or principal place of business, as printed, with its lines joined by ", ".
- is_ssm_document: false if the picture is not an SSM certificate or profile at all.
- confidence: "low" if a character in company_name or registration_number could be read another way. Otherwise "high".
TEXT;

    private const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'company_name' => ['type' => 'string'],
            'registration_number' => ['type' => 'string'],
            'address' => ['type' => 'string'],
            'is_ssm_document' => ['type' => 'boolean'],
            'confidence' => ['type' => 'string', 'enum' => ['high', 'low']],
        ],
        'required' => ['company_name', 'registration_number', 'address', 'is_ssm_document', 'confidence'],
        'additionalProperties' => false,
    ];

    private const TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];

    /** Whether reading is set up at all. Without a key the form works as before and the scan box is hidden. */
    public function enabled(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    /**
     * The values to put in the form (SsmNumbers splits the registration number), or null when the file could not be
     * read. Never throws: a failed reading only means the user types the details.
     *
     * @return array{is_ssm_document: bool, confidence: string, fill: array<string, string>}|null
     */
    public function read(string $contents, string $extension): ?array
    {
        $type = self::TYPES[strtolower($extension)] ?? null;
        if (! $this->enabled() || $type === null) {
            return null;
        }

        try {
            $message = $this->client()->messages->create(
                model: config('services.anthropic.ssm_model', 'claude-haiku-5-5'),
                maxTokens: 2000,
                messages: [['role' => 'user', 'content' => [
                    ['type' => $type === 'application/pdf' ? 'document' : 'image', 'source' => [
                        'type' => 'base64', 'media_type' => $type, 'data' => base64_encode($contents),
                    ]],
                    ['type' => 'text', 'text' => self::PROMPT],
                ]]],
                outputConfig: ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => self::SCHEMA]],
            );
        } catch (Throwable $e) {
            Log::warning('SSM certificate could not be read', ['error' => $e->getMessage()]);

            return null;
        }

        // Only a normal end gives a whole answer: max_tokens cuts it off and refusal gives none.
        if ($message->stopReason !== 'end_turn') {
            Log::warning('SSM certificate reading ended early', ['stop_reason' => $message->stopReason]);

            return null;
        }
        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }
        $printed = json_decode($text, true);

        return is_array($printed) ? self::toForm($printed) : null;
    }

    /**
     * Turns what was printed into form values. Values with an unreadable character ([?]) are left out, so the user
     * types them instead of saving a wrong number.
     *
     * @return array{is_ssm_document: bool, confidence: string, fill: array<string, string>}
     */
    public static function toForm(array $printed): array
    {
        $numbers = SsmNumbers::split((string) ($printed['registration_number'] ?? ''));
        $fill = array_filter([
            'company_name' => self::clean($printed['company_name'] ?? ''),
            'ssm_new_number' => $numbers['new'],
            'ssm_old_number' => $numbers['old'],
            'company_address' => self::clean($printed['address'] ?? ''),
        ], fn ($value) => $value !== null && $value !== '' && ! str_contains($value, '[?]'));

        return [
            'is_ssm_document' => (bool) ($printed['is_ssm_document'] ?? false),
            'confidence' => ($printed['confidence'] ?? 'low') === 'high' ? 'high' : 'low',
            'fill' => $fill,
        ];
    }

    private static function clean(mixed $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $value));
    }

    private function client(): Client
    {
        return new Client(apiKey: config('services.anthropic.key'), requestOptions: [
            'transporter' => new Guzzle(['timeout' => 60.0, 'verify' => CaBundle::getSystemCaRootBundlePath()]),
            'maxRetries' => 1,
        ]);
    }
}
