<?php

namespace Daworks\SimpleNEasyNotification\Mail\Attachments;

use Daworks\SimpleNEasyNotification\Exceptions\SensException;
use Daworks\SimpleNEasyNotification\Http\ApiClient;

/**
 * 예전 Cloud Outbound Mailer 파일 API(POST /api/v1/files)로 올린다.
 *
 * Ncloud 안내에 따르면 기존 API 는 Cloud Outbound Mailer 에서 이관된 SENS 프로젝트
 * (mail-UUID)에서만, 통합(2026-09-17) 후 12개월 동안 쓸 수 있다. 여기서 받은 파일
 * 아이디를 v2 발송의 attachFileIds 가 받아 주는지는 Ncloud 문서에 나와 있지 않다.
 * 운영에 쓰기 전에 한 번 직접 확인해야 한다.
 */
class LegacyFileUploader implements AttachmentUploader
{
    public const DEFAULT_URL = 'https://mail.apigw.ntruss.com/api/v1/files';

    public function __construct(
        protected ApiClient $api,
        protected string $url = self::DEFAULT_URL,
    ) {
    }

    public function upload(string $fileName, string $contents, ?string $contentType = null): string
    {
        $part = ['name' => 'fileList', 'contents' => $contents, 'filename' => $fileName];

        if ($contentType) {
            $part['headers'] = ['Content-Type' => $contentType];
        }

        $response = $this->api->request('POST', '', ['url' => $this->url, 'multipart' => [$part]]);

        $id = $response->get('files.0.fileId');

        if (! is_string($id) || $id === '') {
            throw new SensException(sprintf('첨부 파일(%s) 업로드 응답에 fileId 가 없습니다.', $fileName));
        }

        return $id;
    }
}
