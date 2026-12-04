<?php

namespace Daworks\SimpleNEasyNotification\Mail\Attachments;

/**
 * 메일 첨부 파일을 올리고 attachFileIds 에 넣을 아이디를 돌려준다.
 *
 * SENS 메일 v2 API 에는 아직 파일 업로드 API 가 없어 방식을 바꿔 끼울 수 있게 했다.
 * Ncloud 가 업로드 API 를 내놓으면 구현체만 더하면 된다.
 */
interface AttachmentUploader
{
    /**
     * @return string 파일 아이디
     *
     * @throws \Daworks\SimpleNEasyNotification\Exceptions\SensException
     */
    public function upload(string $fileName, string $contents, ?string $contentType = null): string;
}
