<?php

namespace Daworks\SimpleNEasyNotification\Sms;

use Daworks\SimpleNEasyNotification\Exceptions\SensException;
use Daworks\SimpleNEasyNotification\Http\ApiResponse;
use Daworks\SimpleNEasyNotification\Http\ServiceClient;

/**
 * SMS·LMS·MMS API 클라이언트.
 *
 * @see https://api.ncloud-docs.com/docs/sens-sms-send
 */
class SmsClient extends ServiceClient
{
    protected function configKey(): string
    {
        return 'sms';
    }

    protected function pathPrefix(): string
    {
        return '/sms/v2/services';
    }

    /**
     * 메시지를 발송한다. 발송은 비동기라 응답은 접수 결과(requestId)만 담는다.
     *
     * @param  SmsMessage|array<string, mixed>  $message
     */
    public function send(SmsMessage|array $message): ApiResponse
    {
        $payload = $message instanceof SmsMessage ? $message->toArray() : $message;

        $payload['from'] = preg_replace('/\D/', '', (string) ($payload['from'] ?? $this->config['from'] ?? ''));

        if ($payload['from'] === '') {
            throw SensException::missingConfiguration('sms.from');
        }

        $payload['files'] = $this->resolveFiles($payload['files'] ?? []);

        return $this->call('POST', '/messages', ['json' => static::filled($payload)]);
    }

    /**
     * MMS 첨부 이미지를 올리고 fileId 가 담긴 응답을 돌려준다.
     *
     * jpg/jpeg, 300KB 이하, 1500x1440 이하만 허용된다.
     *
     * @param  string  $contents  이미지 원본 바이트 또는 Base64 문자열
     */
    public function uploadFile(string $fileName, string $contents, bool $isBase64 = false): ApiResponse
    {
        $body = $isBase64
            ? preg_replace('/^data:[^;]*;base64,/', '', $contents)
            : base64_encode($contents);

        return $this->call('POST', '/files', ['json' => ['fileName' => $fileName, 'fileBody' => $body]]);
    }

    /** 요청 아이디로 발송 목록을 조회한다. */
    public function findByRequestId(string $requestId): ApiResponse
    {
        return $this->findMessages(['requestId' => $requestId]);
    }

    /**
     * 조건으로 발송 목록을 조회한다.
     *
     * requestId, requestStartTime+requestEndTime, completeStartTime+completeEndTime 중 하나는 필수.
     *
     * @param  array<string, mixed>  $filters
     */
    public function findMessages(array $filters): ApiResponse
    {
        return $this->call('GET', '/messages', ['query' => $filters]);
    }

    /** 메시지 아이디로 발송 결과를 조회한다. */
    public function findMessage(string $messageId): ApiResponse
    {
        return $this->call('GET', '/messages/'.rawurlencode($messageId));
    }

    /** 예약 발송 상태를 조회한다. */
    public function reservationStatus(string $reserveId): ApiResponse
    {
        return $this->call('GET', '/reservations/'.rawurlencode($reserveId).'/reserve-status');
    }

    /** 예약 발송을 취소한다. */
    public function cancelReservation(string $reserveId): ApiResponse
    {
        return $this->call('DELETE', '/reservations/'.rawurlencode($reserveId));
    }

    /**
     * 아직 올리지 않은 첨부(name+contents)는 올리고 fileId 로 바꾼다.
     *
     * @param  array<int, array<string, mixed>>  $files
     * @return array<int, array{fileId: string}>
     */
    protected function resolveFiles(array $files): array
    {
        return array_map(function (array $file) {
            if (! empty($file['fileId'])) {
                return ['fileId' => (string) $file['fileId']];
            }

            $id = $this->uploadFile((string) ($file['name'] ?? 'image.jpg'), (string) ($file['contents'] ?? ''))
                ->get('fileId');

            return ['fileId' => (string) $id];
        }, array_values($files));
    }
}
