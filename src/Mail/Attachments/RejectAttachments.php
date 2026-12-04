<?php

namespace Daworks\SimpleNEasyNotification\Mail\Attachments;

use Daworks\SimpleNEasyNotification\Exceptions\SensException;
use Daworks\SimpleNEasyNotification\Mail\NcloudTransport;

/**
 * 첨부를 받지 않는다. (mail.attachments = reject)
 *
 * 첨부를 조용히 빼고 보내면 받는 사람은 빠진 줄 모른다. 그래서 보내지 않고 실패시킨다.
 */
class RejectAttachments implements AttachmentUploader
{
    public function upload(string $fileName, string $contents, ?string $contentType = null): string
    {
        throw new SensException(sprintf(
            '첨부 파일(%s)을 보낼 수 없습니다. SENS 메일 v2 API 에는 첨부 업로드 API 가 없습니다. '
            .'mail.attachments 가 reject 입니다. Cloud Outbound Mailer 에서 이관된 프로젝트라면 legacy 로 바꾸고, '
            .'이미 등록한 파일 아이디가 있다면 '.NcloudTransport::HEADER_ATTACH_FILE_IDS.' 헤더로 넘기세요.',
            $fileName
        ));
    }
}
