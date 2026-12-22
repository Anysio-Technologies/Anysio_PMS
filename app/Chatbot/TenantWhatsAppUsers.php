<?php

namespace App\Chatbot;

use Anysio\Chatbot\Contracts\WhatsAppUserResolver;
use App\Models\Tenants;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Finds the tenant who sent a WhatsApp message by the phone number on their tenant record.
 * WhatsApp sends digits with the country code ("60123456789"); tenants may be saved as
 * "012-345 6789" or "+60 12-345 6789", so both are compared as digits with the country code
 * (services.chatbot_whatsapp.country_code, CHATBOT_WHATSAPP_COUNTRY_CODE, default 60). Only tenants, and only when exactly one
 * signed-up tenant has the number: a shared number answers no one. Nor does a company the chatbot is switched off for.
 */
class TenantWhatsAppUsers implements WhatsAppUserResolver
{
    public function user(string $phone): ?Authenticatable
    {
        $phone = self::normalize($phone);
        if (strlen($phone) < 8) return null;

        $tenants = Tenants::query()->with('user')->whereNotNull('user_id')
            ->where('phone', 'like', '%'.substr($phone, -4))
            ->get()
            ->filter(fn ($tenant) => self::normalize((string) $tenant->phone) === $phone && $tenant->user);

        $user = $tenants->pluck('user')->unique('id')->count() === 1 ? $tenants->first()->user : null;

        return $user && app(ChatbotAllowance::class)->openFor($user) ? $user : null;
    }

    /** Digits with the country code: "012-345 6789" and "+60 12 345 6789" both become "60123456789". */
    public static function normalize(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        $country = (string) config('services.chatbot_whatsapp.country_code', '60');

        return str_starts_with($digits, '0') ? $country.substr($digits, 1) : $digits;
    }
}
