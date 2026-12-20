<?php

namespace App\Services\SmartScan;

use App\Models\MeterScan;
use App\Models\User;
use App\Models\UserManagement;
use App\Models\UtilityService;
use Illuminate\Support\Facades\Storage;

/** Smart Scan, the paid add-on: reads water meter photos for customers whose switch is on. */
class SmartScan
{
    public function __construct(private MeterPhotoReader $reader) {}

    /** On when Anysio switched it on for the customer (Edit Manager or the hub), or the customer bought it and it is paid up. */
    public static function enabledFor(?User $manager): bool
    {
        return $manager !== null && (UserManagement::where('user_id', $manager->id)->where('smart_scan', true)->exists()
            || SmartScanAddon::onFor($manager));
    }

    public function available(): bool
    {
        return $this->reader->enabled();
    }

    /**
     * Reads one photo. With $service the photo was taken from that meter's row; without it the meter is found by the
     * serial number on the photo. The same photo sent twice is not read (or paid for) again.
     */
    public function scan(User $manager, string $photo, ?UtilityService $service, ?User $by): ?MeterScan
    {
        $sha = hash('sha256', $photo);
        $meters = $this->meters($manager);
        $same = MeterScan::where('management_user_id', $manager->id)->where('photo_sha256', $sha)->latest()->first();
        if ($same) {
            // Reuse what was read, but match the meter again: the meters, their numbers or the row may have changed
            // since, and a photo once kept in a wrong row must not follow it there again.
            $meterId = $this->meterFor((string) ($same->reading['serial'] ?? ''), $service, $meters);
            if ($same->utility_id === null || $same->utility_service_id === $meterId) {
                $same->update(['utility_service_id' => $meterId]);
                return $same;
            }
            // Already saved with another meter's reading: keep that link and give this use its own record.
            $copy = $same->replicate(['utility_id']);
            $copy->fill(['utility_service_id' => $meterId, 'scanned_by' => $by?->id])->save();
            return $copy;
        }
        $read = $this->reader->read($photo, function (string $serial) use ($service, $meters) {
            $meter = $service ?? $meters->firstWhere('id', MeterMatcher::match($serial, $meters));
            return $meter ? $this->wheels($meter) : null;
        });
        if ($read === null) return null;
        $folder = 'meter-scans/'.$manager->id;
        Storage::disk(MeterScan::DISK)->put("$folder/$sha.jpg", $read['photo']);
        Storage::disk(MeterScan::DISK)->put("$folder/$sha-cut.jpg", $read['cut']);
        return MeterScan::create([
            'management_user_id' => $manager->id,
            'utility_service_id' => $this->meterFor($read['reading']['serial'], $service, $meters),
            'scanned_by' => $by?->id, 'photo_sha256' => $sha,
            'photo_path' => "$folder/$sha.jpg", 'cut_path' => "$folder/$sha-cut.jpg",
            'reading' => $read['reading'], 'usage' => $read['usage'],
        ]);
    }

    /**
     * The meter a photo belongs to: the row's meter, unless the number printed on the photo is clearly another meter's
     * (the wrong meter was photographed); without a row, the meter whose number matches.
     */
    private function meterFor(string $serial, ?UtilityService $service, $meters): ?string
    {
        $matched = MeterMatcher::match($serial, $meters);
        if (!$service) return $matched;
        $readable = strlen(MeterReading::plainSerial($serial)) >= 4;
        if (!$readable || trim((string) $service->meter_number) === '' || MeterMatcher::match($serial, collect([$service])) !== null) return $service->id;
        return $matched;
    }

    /** The customer's water meters that take readings. */
    public function meters(User $manager)
    {
        return UtilityService::forManagement($manager->id)->where('type', 'water')->where('billing_method', 'metered')
            ->whereIn('status', ['active', 'unconfirmed'])->get(['id', 'meter_number', 'management_user_id']);
    }

    /** How many black and red wheels the meter has, from the last saved reading that came from a clear photo. */
    public function wheels(UtilityService $service): ?array
    {
        $scan = MeterScan::where('utility_service_id', $service->id)->whereNotNull('utility_id')->latest()->get()
            ->first(fn ($s) => ($s->reading['value'] ?? null) !== null);
        return $scan ? $scan->reading['wheels'] : null;
    }
}
