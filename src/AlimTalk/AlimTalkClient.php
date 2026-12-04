<?php

namespace Daworks\SimpleNEasyNotification\AlimTalk;

use Daworks\SimpleNEasyNotification\Exceptions\SensException;
use Daworks\SimpleNEasyNotification\Http\ApiResponse;
use Daworks\SimpleNEasyNotification\Http\ServiceClient;

/**
 * 카카오 알림톡 API 클라이언트.
 *
 * @see https://api.ncloud-docs.com/docs/sens-alimtalk-send
 */
class AlimTalkClient extends ServiceClient
{
    protected function configKey(): string
    {
        return 'alimtalk';
    }

    protected function pathPrefix(): string
    {
        return '/alimtalk/v2/services';
    }

    public function channelId(): string
    {
        $id = (string) ($this->config['channel_id'] ?? '');

        if ($id === '') {
            throw SensException::missingConfiguration($this->configKey().'.channel_id');
        }

        return $id;
    }

    /**
     * 알림톡을 발송한다.
     *
     * @param  AlimTalkMessage|array<string, mixed>  $message
     */
    public function send(AlimTalkMessage|array $message): ApiResponse
    {
        $payload = $message instanceof AlimTalkMessage ? $message->toArray() : $message;

        if (empty($payload['plusFriendId'])) {
            $payload['plusFriendId'] = $this->channelId();
        }

        return $this->call('POST', '/messages', ['json' => static::filled($payload)]);
    }

    /** 요청 아이디로 발송 목록을 조회한다. */
    public function findByRequestId(string $requestId): ApiResponse
    {
        return $this->findMessages(['requestId' => $requestId]);
    }

    /**
     * 조건으로 발송 목록을 조회한다. requestId 가 없으면 채널 아이디가 필요하며,
     * 지정하지 않으면 설정값을 쓴다.
     *
     * @param  array<string, mixed>  $filters
     */
    public function findMessages(array $filters): ApiResponse
    {
        if (empty($filters['requestId']) && empty($filters['plusFriendId'])) {
            $filters['plusFriendId'] = $this->channelId();
        }

        return $this->call('GET', '/messages', ['query' => $filters]);
    }

    public function findMessage(string $messageId): ApiResponse
    {
        return $this->call('GET', '/messages/'.rawurlencode($messageId));
    }

    public function reservationStatus(string $reserveId): ApiResponse
    {
        return $this->call('GET', '/reservations/'.rawurlencode($reserveId).'/reserve-status');
    }

    public function cancelReservation(string $reserveId): ApiResponse
    {
        return $this->call('DELETE', '/reservations/'.rawurlencode($reserveId));
    }
}
