<?php

namespace Daworks\SimpleNEasyNotification\Mail;

use Daworks\SimpleNEasyNotification\Http\ApiResponse;
use Daworks\SimpleNEasyNotification\Http\ServiceClient;

/**
 * SENS 메일 v2 API 클라이언트.
 *
 * Cloud Outbound Mailer 가 SENS 로 통합(2026-09-17)되며 새로 생긴 API 다.
 * 성공 응답은 202 이고, 오류 본문은 {"error": {"errorCode": ..., "message": ...}} 형태다.
 *
 * 라라벨 메일(Mail::, Mailable, 메일 알림)은 transport 로 이 클라이언트를 쓴다.
 * 템플릿 발송·주소록 그룹 발송·치환 변수처럼 Mailable 로 표현하기 어려운 발송은
 * 이 클라이언트를 직접 쓴다.
 *
 * @see https://api.ncloud-docs.com/docs/sens-mail-request-create
 */
class MailClient extends ServiceClient
{
    protected function configKey(): string
    {
        return 'mail';
    }

    protected function pathPrefix(): string
    {
        return '/mail/v2/services';
    }

    /**
     * 메일 발송을 요청한다. 접수 결과(requestId, requestCount)만 돌려준다.
     *
     * @param  array<string, mixed>  $payload  API 요청 바디 그대로
     */
    public function send(array $payload): ApiResponse
    {
        return $this->call('POST', '/requests', ['json' => $payload]);
    }

    /**
     * 발송 요청 상태를 조회한다. 끝나지 않았으면 응답 헤더 retry-after(초)가 다음 조회 간격이다.
     */
    public function findRequest(string $requestId): ApiResponse
    {
        return $this->call('GET', '/requests/'.rawurlencode($requestId));
    }

    /**
     * 발송 요청 목록을 조회한다. fromDateTime·toDateTime(ISO 8601, 오프셋 포함) 은 필수다.
     * status 는 배열로 여러 값을 줄 수 있다.
     *
     * @param  array<string, mixed>  $filters
     */
    public function findRequests(array $filters): ApiResponse
    {
        return $this->call('GET', '/requests', ['query' => $filters]);
    }

    /**
     * 발송 요청에 속한 메일 목록을 조회한다.
     *
     * @param  array<string, mixed>  $filters  mailId, recipientAddress, title, status, pageNo, pageSize, sort
     */
    public function findMails(string $requestId, array $filters = []): ApiResponse
    {
        return $this->call('GET', '/requests/'.rawurlencode($requestId).'/mails', ['query' => $filters]);
    }

    /** 메일 한 건의 상세(본문·첨부·수신자별 결과)를 조회한다. */
    public function findMail(string $requestId, string $mailId): ApiResponse
    {
        return $this->call('GET', '/requests/'.rawurlencode($requestId).'/mails/'.rawurlencode($mailId));
    }

    protected function call(string $method, string $path, array $options = []): ApiResponse
    {
        $lang = (string) ($this->config['lang'] ?? '');

        if ($lang !== '') {
            $options['headers'] = ($options['headers'] ?? []) + ['x-ncp-lang' => $lang];
        }

        return parent::call($method, $path, $options);
    }
}
