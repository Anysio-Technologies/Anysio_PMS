<?php

namespace App\Services\SmartScan;

use Anthropic\Client;
use Composer\CaBundle\CaBundle;
use GuzzleHttp\Client as Guzzle;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads one water meter photo with the Claude API, the way OCR-Master's meter test found best (exam: 20 of 30 right,
 * 7 marked "?" for a person, RM0.04 a photo). Step 1: a cheap model finds the number window and the serial number.
 * Step 2: the window is cut out and enlarged, and a stronger model reads it from two copies, one turned 180 degrees.
 * It only reads; a person always confirms the reading before it is saved.
 */
class MeterPhotoReader
{
    private const FIND_PROMPT = <<<'TEXT'
This is a photo of one water meter, %d pixels wide and %d pixels high. Find the window with the number wheels (black and
red digits).

- box: the window's left, top, right and bottom edges in pixels of this photo, as it is, with x from the left and y from
  the top.
- turn: how many degrees the photo must be turned clockwise so the digits read the right way up: 0, 90, 180 or 270.
- serial_number: the meter's serial number printed on its face.
TEXT;

    private const FIND_SCHEMA = [
        'type' => 'object',
        'properties' => [
            'box' => ['type' => 'object', 'properties' => [
                'left' => ['type' => 'integer'], 'top' => ['type' => 'integer'], 'right' => ['type' => 'integer'], 'bottom' => ['type' => 'integer'],
            ], 'required' => ['left', 'top', 'right', 'bottom'], 'additionalProperties' => false],
            'turn' => ['type' => 'integer', 'enum' => [0, 90, 180, 270]],
            'serial_number' => ['type' => 'string'],
        ],
        'required' => ['box', 'turn', 'serial_number'],
        'additionalProperties' => false,
    ];

    private const READ_PROMPT = <<<'TEXT'
This is a photo of one water meter. It may be upside down or sideways: turn it in your mind until the printing reads the
right way up before you read anything.

- black_digits: the black number wheels (cubic metres), left to right, with any leading zeros.
- red_digits: the red number wheels (litres), left to right.
- serial_number: the meter's serial number printed on its face.
- A wheel caught between two digits counts as the lower one, the digit it is leaving. Between 9 and 0, it is 9.
- Write ? for a digit you cannot see, such as one covered by dirt or glare. Never guess a hidden digit.
- confidence: "low" if any digit could be read another way. Otherwise "high".
- unclear: say which digits are uncertain and why. Empty if none.
TEXT;

    private const WHEELS_NOTE = "\n\nThis meter has %d black wheels and %d red wheels.";

    private const CUT_NOTE = "\n\nThese two images are the same cut-out of the meter's number window, enlarged. One of them is upside down. Read from the one where the digits and the printing read the right way up. The serial number may not be in it: leave serial_number empty then.";

    private const READ_SCHEMA = [
        'type' => 'object',
        'properties' => [
            'black_digits' => ['type' => 'string'],
            'red_digits' => ['type' => 'string'],
            'serial_number' => ['type' => 'string'],
            'confidence' => ['type' => 'string', 'enum' => ['high', 'low']],
            'unclear' => ['type' => 'string'],
        ],
        'required' => ['black_digits', 'red_digits', 'serial_number', 'confidence', 'unclear'],
        'additionalProperties' => false,
    ];

    /** USD per million input and output tokens. */
    private const PRICES = ['claude-haiku-5-5' => [0.10, 0.50], 'claude-sonnet-5-5' => [2.00, 10.00]];

    public function enabled(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    /**
     * @param  string  $photo  the photo's bytes (JPEG, PNG or WebP)
     * @param  callable(string):?array|null  $wheelsFor  given the serial number found in step 1, the meter's black and red
     *                                                  wheel counts when an earlier reading shows them
     * @return array|null  null when the photo could not be read at all; see MeterReading for the fields
     */
    public function read(string $photo, ?callable $wheelsFor = null): ?array
    {
        if (!$this->enabled()) return null;
        $upright = self::upright($photo);
        if ($upright === null) return null;
        [$jpeg, $width, $height] = $upright;
        $usage = [];
        try {
            $found = $this->ask(config('services.anthropic.meter_find_model'), [$jpeg], sprintf(self::FIND_PROMPT, $width, $height), self::FIND_SCHEMA, $usage);
            if ($found === null) return null;
            $cut = self::cutOut($jpeg, $found['box'], $found['turn']);
            if ($cut === null) return null;
            $wheels = $wheelsFor ? $wheelsFor($found['serial_number']) : null;
            $prompt = self::READ_PROMPT.($wheels ? sprintf(self::WHEELS_NOTE, $wheels[0], $wheels[1]) : '').self::CUT_NOTE;
            $read = $this->ask(config('services.anthropic.meter_read_model'), [$cut, self::turned($cut)], $prompt, self::READ_SCHEMA, $usage);
            if ($read === null) return null;
        } catch (Throwable $e) {
            Log::warning('Meter photo could not be read', ['error' => $e->getMessage()]);
            return null;
        }
        if (trim($read['serial_number']) === '') $read['serial_number'] = $found['serial_number'];

        return ['reading' => MeterReading::from($read), 'photo' => $jpeg, 'cut' => $cut,
            'usage' => ['calls' => $usage, 'usd' => round(array_sum(array_column($usage, 'usd')), 6)]];
    }

    /** Sends images and a prompt, and returns the JSON answer, or null when the answer is cut off or refused. */
    protected function ask(string $model, array $images, string $prompt, array $schema, array &$usage): ?array
    {
        $content = array_map(fn ($image) => ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => base64_encode($image)]], $images);
        $content[] = ['type' => 'text', 'text' => $prompt];
        $message = $this->client()->messages->create(model: $model, maxTokens: 16000, messages: [['role' => 'user', 'content' => $content]],
            outputConfig: ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => $schema]]);
        [$in, $out] = self::PRICES[$model] ?? [0, 0];
        $usage[] = ['model' => $model, 'input_tokens' => $message->usage->inputTokens, 'output_tokens' => $message->usage->outputTokens,
            'usd' => ($message->usage->inputTokens * $in + $message->usage->outputTokens * $out) / 1e6];
        // Only a normal end gives a whole answer: max_tokens cuts it off and refusal gives none.
        if ($message->stopReason !== 'end_turn') {
            Log::warning('Meter photo reading ended early', ['stop_reason' => $message->stopReason]);
            return null;
        }
        $text = '';
        foreach ($message->content as $block) if ($block->type === 'text') $text .= $block->text;
        $answer = json_decode($text, true);
        return is_array($answer) ? $answer : null;
    }

    /** The photo as a JPEG at most 2000 pixels long, turned as the phone's EXIF tag says, so pixel boxes match what the model sees. */
    public static function upright(string $photo): ?array
    {
        $image = @imagecreatefromstring($photo);
        if (!$image) return null;
        if (function_exists('exif_read_data') && str_starts_with($photo, "\xFF\xD8")) {
            $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($photo));
            $image = match ((int) ($exif['Orientation'] ?? 1)) {
                3 => imagerotate($image, 180, 0), 6 => imagerotate($image, -90, 0), 8 => imagerotate($image, 90, 0), default => $image,
            };
        }
        $scale = min(1, 2000 / max(imagesx($image), imagesy($image)));
        if ($scale < 1) $image = imagescale($image, (int) round(imagesx($image) * $scale), (int) round(imagesy($image) * $scale), IMG_BICUBIC);
        return [self::jpeg($image), imagesx($image), imagesy($image)];
    }

    /** Cuts the window out with a margin, turns it as found and enlarges it so the wheels are large. */
    public static function cutOut(string $jpeg, array $box, int $turn): ?string
    {
        $image = imagecreatefromstring($jpeg);
        [$w, $h] = [imagesx($image), imagesy($image)];
        $left = max(0, min($w - 1, $box['left'])); $top = max(0, min($h - 1, $box['top']));
        $bw = max(10, min($w, $box['right']) - $left);
        $bh = max(10, min($h, $box['bottom']) - $top);
        $margin = max($bw, $bh) * 0.35;
        $x = (int) max(0, $left - $margin);
        $y = (int) max(0, $top - $margin);
        $cut = imagecrop($image, ['x' => $x, 'y' => $y,
            'width' => (int) max(1, min($w - $x, $bw + 2 * $margin)), 'height' => (int) max(1, min($h - $y, $bh + 2 * $margin))]);
        if (!$cut) return null;
        if ($turn) $cut = imagerotate($cut, -$turn, 0); // imagerotate turns anticlockwise
        $scale = 1400 / max(imagesx($cut), imagesy($cut));
        $cut = imagescale($cut, (int) round(imagesx($cut) * $scale), (int) round(imagesy($cut) * $scale), IMG_BICUBIC);
        return self::jpeg($cut);
    }

    private static function turned(string $jpeg): string
    {
        return self::jpeg(imagerotate(imagecreatefromstring($jpeg), 180, 0));
    }

    private static function jpeg(\GdImage $image): string
    {
        ob_start();
        imagejpeg($image, null, 90);
        return (string) ob_get_clean();
    }

    private function client(): Client
    {
        return new Client(apiKey: config('services.anthropic.key'), requestOptions: [
            'transporter' => new Guzzle(['timeout' => 60.0, 'verify' => CaBundle::getSystemCaRootBundlePath()]),
            'maxRetries' => 1,
        ]);
    }
}
