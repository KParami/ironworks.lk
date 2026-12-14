<?php

namespace App\Infrastructure\Push;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Firebase Cloud Messaging HTTP v1 (IW-104). Not active: needs the owner's Firebase project and a service-account key
 * file kept on the server outside the web root and outside Git (`IRONWORKS_FCM_CREDENTIALS`). The short-lived access
 * token is kept only in this process's memory, never in the database, cache or logs.
 */
class FcmPushGateway implements PushGateway
{
    private ?string $accessToken = null;

    private int $expiresAt = 0;

    /** @param array{client_email: string, private_key: string, token_uri?: string} $account */
    public function __construct(private readonly string $projectId, private readonly array $account) {}

    public static function fromFile(string $projectId, string $path): self
    {
        $json = is_readable($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($json) || ! is_string($json['client_email'] ?? null) || ! is_string($json['private_key'] ?? null) || $projectId === '') {
            throw new RuntimeException('FCM is selected but the project id or service-account file is missing or invalid.');
        }

        return new self($projectId, $json);
    }

    public function enabled(): bool
    {
        return true;
    }

    public function send(string $token, string $title, string $body, array $data): string
    {
        $res = Http::withToken($this->token())->timeout(10)->acceptJson()
            ->post("https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send", ['message' => [
                'token' => $token, 'notification' => ['title' => $title, 'body' => $body], 'data' => $data,
                'android' => ['priority' => 'high'],
            ]]);
        if ($res->successful()) {
            return self::SENT;
        }
        $code = (string) ($res->json('error.details.0.errorCode') ?? $res->json('error.status') ?? '');
        if ($res->status() === 404 || in_array($code, ['UNREGISTERED', 'INVALID_ARGUMENT'], true)) {
            return self::INVALID_TOKEN;
        }

        return self::FAILED;
    }

    /** OAuth access token from a self-signed service-account JWT (RS256), reused until shortly before it expires. */
    private function token(): string
    {
        if ($this->accessToken !== null && time() < $this->expiresAt - 60) {
            return $this->accessToken;
        }
        $uri = $this->account['token_uri'] ?? 'https://oauth2.googleapis.com/token';
        $now = time();
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode([
            'iss' => $this->account['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => $uri, 'iat' => $now, 'exp' => $now + 3600,
        ]));
        if (! openssl_sign($unsigned, $sig, $this->account['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('FCM key could not sign.');
        }
        $res = Http::asForm()->timeout(10)->post($uri, ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $unsigned.'.'.$b64($sig)]);
        if (! $res->successful() || ! is_string($res->json('access_token'))) {
            throw new RuntimeException('FCM sign-in failed (HTTP '.$res->status().').');
        }
        $this->accessToken = $res->json('access_token');
        $this->expiresAt = $now + (int) ($res->json('expires_in') ?? 3600);

        return $this->accessToken;
    }
}
