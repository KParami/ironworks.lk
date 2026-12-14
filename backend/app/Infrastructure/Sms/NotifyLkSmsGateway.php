<?php

namespace App\Infrastructure\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Notify.lk adapter (IW-105; OD-10 primary candidate, **not chosen yet**). Off unless `IRONWORKS_SMS_DRIVER=notifylk`
 * and all three credentials are set in the server `.env` (never in Git or the CMS). Sends with POST so the key is never
 * part of a URL that could be logged; Sinhala/Tamil text is sent as Unicode. Errors never include the key or the number.
 * API as published at developer.notify.lk (checked 2026-12-14): POST https://app.notify.lk/api/v1/send,
 * `to` as 94XXXXXXXXX, success `{"status":"success"}`.
 */
class NotifyLkSmsGateway implements SmsGateway
{
    public const ENDPOINT = 'https://app.notify.lk/api/v1/send';

    /** Provider limit for one message. */
    public const MAX_LENGTH = 621;

    public function __construct(private readonly string $userId, private readonly string $apiKey, private readonly string $senderId)
    {
        if ($userId === '' || $apiKey === '' || $senderId === '') {
            throw new \InvalidArgumentException('Notify.lk is selected but its user id, API key or sender id is missing.');
        }
    }

    public function send(string $e164, string $message): void
    {
        if (preg_match('/^\+94\d{9}$/', $e164) !== 1) {
            throw new SmsUnavailable('Only Sri Lankan numbers can be sent through Notify.lk.');
        }
        $message = mb_substr($message, 0, self::MAX_LENGTH);
        $form = ['user_id' => $this->userId, 'api_key' => $this->apiKey, 'sender_id' => $this->senderId, 'to' => substr($e164, 1), 'message' => $message];
        if (preg_match('/[^\x00-\x7F]/', $message) === 1) {
            $form['type'] = 'unicode';
        }
        try {
            $res = Http::asForm()->acceptJson()->timeout(10)->connectTimeout(5)->post(self::ENDPOINT, $form);
        } catch (ConnectionException) {
            throw new SmsUnavailable('SMS provider could not be reached.');
        }
        if (! $res->successful() || $res->json('status') !== 'success') {
            throw new SmsUnavailable('SMS provider refused the message (HTTP '.$res->status().').');
        }
    }
}
