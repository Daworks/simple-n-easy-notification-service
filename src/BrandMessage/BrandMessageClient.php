<?php

namespace Daworks\SimpleNEasyNotification\BrandMessage;

use Daworks\SimpleNEasyNotification\Exceptions\SensException;
use Daworks\SimpleNEasyNotification\Http\ApiResponse;
use Daworks\SimpleNEasyNotification\Http\ServiceClient;

/**
 * 카카오 브랜드 메시지 API 클라이언트.
 *
 * 알림톡과 같은 Biz Message 서비스 아이디를 쓴다. 브랜드 메시지 API 에는
 * 예약 상태 조회·취소가 없다.
 *
 * @see https://api.ncloud-docs.com/docs/sens-brandmessage-send
 */
class BrandMessageClient extends ServiceClient
{
    /** 이미지 업로드의 imageType 값 */
    public const IMAGE_BASIC = 'BASIC';

    public const IMAGE_WIDE = 'WIDE';

    public const IMAGE_WIDE_ITEM_LIST_MAIN = 'WIDE_ITEM_LIST_MAIN';

    public const IMAGE_WIDE_ITEM_LIST_SUB = 'WIDE_ITEM_LIST_SUB';

    public const IMAGE_CAROUSEL_FEED = 'CAROUSEL_FEED';

    public const IMAGE_CAROUSEL_COMMERCE = 'CAROUSEL_COMMERCE';

    protected function configKey(): string
    {
        return 'brand_message';
    }

    protected function pathPrefix(): string
    {
        return '/brandmessage/v2/services';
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
     * 브랜드 메시지를 발송한다.
     *
     * @param  BrandMessage|array<string, mixed>  $message
     */
    public function send(BrandMessage|array $message): ApiResponse
    {
        $payload = $message instanceof BrandMessage ? $message->toArray() : $message;

        if (empty($payload['plusFriendId'])) {
            $payload['plusFriendId'] = $this->channelId();
        }

        return $this->call('POST', '/messages', ['json' => static::filled($payload)]);
    }

    /**
     * 발송 목록을 조회한다. 최근 30일 이내만 조회된다.
     *
     * requestId, requestStartTime+requestEndTime, completeStartTime+completeEndTime 중 하나는 필수.
     * 다음 페이지는 응답의 nextToken 을 filters 에 넣어 다시 부른다.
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

    public function findByRequestId(string $requestId): ApiResponse
    {
        return $this->findMessages(['requestId' => $requestId]);
    }

    public function findMessage(string $messageId): ApiResponse
    {
        return $this->call('GET', '/messages/'.rawurlencode($messageId));
    }

    /**
     * 템플릿 목록을 조회한다. 페이지는 pageIndex(0부터)·pageSize 로 넘긴다.
     *
     * @param  array<string, mixed>  $filters  templateCode, templateName, messageType, pageIndex, pageSize
     */
    public function templates(array $filters = []): ApiResponse
    {
        $filters['plusFriendId'] ??= $this->channelId();

        return $this->call('GET', '/templates', ['query' => $filters]);
    }

    /**
     * 메시지에 쓸 이미지를 올린다. jpg·png, 5MB 이하.
     * 응답의 imageId·imageUrl 을 BrandMessage::image() 에 넣는다.
     *
     * @param  string  $contents  이미지 원본 바이트
     */
    public function uploadImage(string $fileName, string $contents, string $imageType = self::IMAGE_BASIC): ApiResponse
    {
        return $this->call('POST', '/images', ['multipart' => [
            ['name' => 'imageType', 'contents' => $imageType],
            ['name' => 'imageFile', 'contents' => $contents, 'filename' => $fileName],
        ]]);
    }
}
