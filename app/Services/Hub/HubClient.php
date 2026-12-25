<?php

namespace App\Services\Hub;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Talks to the Anysio hub: OAuth sign-in (authorization code + PKCE) and server calls
 * (client credentials, scope "accounts").
 */
class HubClient
{
    private const TOKEN_CACHE_KEY = 'hub.client-token';

    public function authorizeUrl(string $state, string $codeChallenge): string
    {
        return config('hub.url').'/oauth/authorize?'.http_build_query([
            'client_id' => config('hub.client_id'),
            'redirect_uri' => route('hub.callback'),
            'response_type' => 'code',
            'scope' => '',
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ]);
    }

    /** @return string access token for the person who signed in */
    public function exchangeCode(string $code, string $codeVerifier): string
    {
        $response = $this->send(fn () => $this->http()->asForm()->post(config('hub.url').'/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => config('hub.client_id'),
            'client_secret' => config('hub.client_secret'),
            'redirect_uri' => route('hub.callback'),
            'code' => $code,
            'code_verifier' => $codeVerifier,
        ]));

        return (string) $response->json('access_token');
    }

    /** @return array{user: array, subscription: ?array, organisation: ?array} */
    public function me(string $accessToken): array
    {
        return $this->send(fn () => $this->http()->withToken($accessToken)->get(config('hub.url').'/api/v1/me'))->json();
    }

    /** Ask the hub for a login for someone PMS manages. Returns the hub user payload. */
    public function invite(string $email, string $name, bool $notify = true): array
    {
        return $this->send(fn () => $this->server()->post(config('hub.url').'/api/v1/accounts/invite', [
            'email' => $email, 'name' => $name, 'notify' => $notify,
        ]))->json('user');
    }

    /**
     * Create the Anysio account for someone signing up on the PMS register page.
     *
     * @param  array{name: string, email: string, password: string, plan_code?: ?string, account_role?: ?string}  $data
     * @return array{user: array, subscription: ?array}
     */
    public function register(array $data): array
    {
        return $this->send(fn () => $this->server()->post(config('hub.url').'/api/v1/accounts/register', $data + [
            'terms_accepted' => true,
        ]))->json();
    }

    /**
     * Send a subscription receipt the customer uploaded in PMS to the hub, where a platform admin reviews it.
     * The PMS payment id is reused, so a retry is recognised instead of counted twice.
     */
    public function submitPayment(string $hubUserId, string $invoiceId, string $paymentId, string $fileContents, string $fileName, ?string $reference): array
    {
        return $this->send(fn () => $this->server()->attach('proof', $fileContents, $fileName)
            ->post(config('hub.url').'/api/v1/accounts/'.$hubUserId.'/invoices/'.$invoiceId.'/payments', array_filter([
                'id' => $paymentId, 'reference' => $reference,
            ], fn ($value) => $value !== null)))->json('payment');
    }

    /**
     * The paid plans a demo customer can move to.
     *
     * @return array{can_choose: bool, plans: list<array>}
     */
    public function plans(string $hubUserId): array
    {
        return $this->send(fn () => $this->server()->get(config('hub.url').'/api/v1/accounts/'.$hubUserId.'/plans'))->json();
    }

    /**
     * A demo customer chose a plan. A paid plan comes back with its first invoice.
     *
     * @return array{subscription: array, invoice: ?array}
     */
    public function choosePlan(string $hubUserId, string $planId): array
    {
        return $this->send(fn () => $this->server()->post(config('hub.url').'/api/v1/accounts/'.$hubUserId.'/subscription/plan', [
            'plan_id' => $planId,
        ]))->json();
    }

    /** The subscription invoice and receipt templates, and who issues them (HubDocumentTemplates). */
    public function syncDocumentTemplates(array $payload): array
    {
        return (array) $this->send(fn () => $this->server()->put(config('hub.url').'/api/v1/document-templates', $payload))->json('active');
    }

    /** The account and the Anysio products it can open. */
    public function account(string $hubUserId): array
    {
        return $this->send(fn () => $this->server()->get(config('hub.url').'/api/v1/accounts/'.$hubUserId))->json();
    }

    public function subscription(string $hubUserId): ?array
    {
        return $this->send(fn () => $this->server()->get(config('hub.url').'/api/v1/accounts/'.$hubUserId.'/subscription'))->json('subscription');
    }

    private function server(): PendingRequest
    {
        return $this->http()->withToken($this->clientToken());
    }

    private function clientToken(): string
    {
        $cached = Cache::get(self::TOKEN_CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->send(fn () => $this->http()->asForm()->post(config('hub.url').'/oauth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => config('hub.client_id'),
            'client_secret' => config('hub.client_secret'),
            'scope' => 'accounts',
        ]));
        $token = (string) $response->json('access_token');
        Cache::put(self::TOKEN_CACHE_KEY, $token, max(60, (int) $response->json('expires_in', 3600) - 60));

        return $token;
    }

    private function http(): PendingRequest
    {
        // The live server's firewall answers 403 to PHP's default "GuzzleHttp" user agent.
        return Http::acceptJson()->withUserAgent('AnysioPMS/1.0')->timeout(config('hub.timeout'));
    }

    private function send(callable $request): Response
    {
        try {
            return $request()->throw();
        } catch (RequestException $e) {
            if ($e->response->status() === 401) {
                Cache::forget(self::TOKEN_CACHE_KEY);
            }
            Log::warning('Anysio hub request failed', ['status' => $e->response->status(), 'body' => mb_substr($e->response->body(), 0, 500)]);
            $message = $e->response->json('message');
            throw new HubException(is_string($message) && $e->response->status() === 422 ? $message : HubException::unavailable()->getMessage(), previous: $e);
        } catch (ConnectionException $e) {
            Log::warning('Anysio hub unreachable', ['error' => $e->getMessage()]);
            throw HubException::unavailable();
        }
    }
}
