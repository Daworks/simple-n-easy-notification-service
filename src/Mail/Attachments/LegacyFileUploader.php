<?php

namespace Daworks\SimpleNEasyNotification\Mail\Attachments;

use Daworks\SimpleNEasyNotification\Exceptions\SensException;
use Daworks\SimpleNEasyNotification\Http\ApiClient;

/**
 * 예전 Cloud Outbound Mailer 파일 API(POST /api/v1/files)로 올린다.
 *
 * 첨부마다 이 API 로 한 번씩 올리고, 응답의 fileId 를 SENS 메일 v2 발송의
 * attachFileIds 에 넣는다. Cloud Outbound Mailer 에서 이관된 SENS 프로젝트에서
 * 이 방식으로 보낸 메일에 첨부가 실제로 붙어 오는 것을 확인했다(2026-12-04).
 *
 * 기존 API 는 이관된 프로젝트에서만, 통합(2026-09-17) 후 12개월 동안 쓸 수 있다.
 * 그 뒤에는 SENS 메일 v2 에 첨부 업로드 API 가 생겨야 첨부를 보낼 수 있다.
 *
 * 이 파일 API 는 가끔 응답 없이 멈춘다. 응답을 받지 못한 실패(연결 실패·타임아웃)만
 * 정해진 횟수까지 다시 올린다. 4xx·5xx 응답은 다시 올려도 같으므로 바로 던진다.
 */
class LegacyFileUploader implements AttachmentUploader
{
    public const DEFAULT_URL = 'https://mail.apigw.ntruss.com/api/v1/files';

    public const DEFAULT_ATTEMPTS = 3;

    public function __construct(
        protected ApiClient $api,
        protected string $url = self::DEFAULT_URL,
        protected int $attempts = self::DEFAULT_ATTEMPTS,
    ) {
        $this->attempts = max(1, $attempts);
    }

    public function upload(string $fileName, string $contents, ?string $contentType = null): string
    {
        $part = ['name' => 'fileList', 'contents' => $contents, 'filename' => $fileName];

        if ($contentType) {
            $part['headers'] = ['Content-Type' => $contentType];
        }

        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                $response = $this->api->request('POST', '', ['url' => $this->url, 'multipart' => [$part]]);
                break;
            } catch (SensException $e) {
                if ($attempt >= $this->attempts || ! static::isRetryable($e)) {
                    throw new SensException(
                        sprintf('첨부 파일(%s) 업로드에 실패했습니다. (%d회 시도) %s', $fileName, $attempt, $e->getMessage()),
                        (int) $e->getCode(),
                        $e
                    );
                }
            }
        }

        $id = $response->get('files.0.fileId');

        if (! is_string($id) || $id === '') {
            throw new SensException(sprintf('첨부 파일(%s) 업로드 응답에 fileId 가 없습니다.', $fileName));
        }

        return $id;
    }

    /** 응답을 받지 못한 실패(연결 실패·타임아웃)만 다시 시도한다. */
    protected static function isRetryable(SensException $e): bool
    {
        return $e->getStatusCode() === null && $e->getPrevious() !== null;
    }
}
