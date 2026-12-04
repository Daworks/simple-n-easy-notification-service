<?php

namespace Daworks\SimpleNEasyNotification\Sms;

/**
 * SMS·LMS·MMS 메시지 빌더.
 *
 * 종류를 정하지 않으면 내용에 맞춰 고른다. 첨부가 있으면 MMS, 제목이 있거나
 * 본문이 90바이트(EUC-KR 기준)를 넘으면 LMS, 나머지는 SMS.
 *
 *     (new SmsMessage('인증번호는 123456 입니다.'))->to('01012345678');
 */
class SmsMessage
{
    public const SMS = 'SMS';

    public const LMS = 'LMS';

    public const MMS = 'MMS';

    /** SMS 한 건에 담을 수 있는 최대 바이트(EUC-KR). */
    public const SMS_MAX_BYTES = 90;

    protected ?string $type = null;

    protected string $contentType = 'COMM';

    protected string $countryCode = '82';

    protected ?string $from = null;

    protected ?string $subject = null;

    /** @var array<int, array<string, string>> */
    protected array $recipients = [];

    /** @var array<int, array<string, string>> */
    protected array $files = [];

    protected ?string $reserveTime = null;

    protected ?string $reserveTimeZone = null;

    public function __construct(protected string $content = '')
    {
    }

    public static function create(string $content = ''): static
    {
        return new static($content);
    }

    public function content(string $content): static
    {
        $this->content = $content;

        return $this;
    }

    /** 수신 번호. 여러 번 부르면 수신자가 늘어난다. 수신자별 내용·제목을 따로 줄 수 있다. */
    public function to(string $to, ?string $content = null, ?string $subject = null): static
    {
        $this->recipients[] = array_filter([
            'to' => preg_replace('/\D/', '', $to),
            'content' => $content,
            'subject' => $subject,
        ], fn ($v) => $v !== null && $v !== '');

        return $this;
    }

    public function hasRecipients(): bool
    {
        return $this->recipients !== [];
    }

    /** SMS, LMS, MMS 중 하나. 정하지 않으면 자동으로 고른다. */
    public function type(string $type): static
    {
        $this->type = strtoupper($type);

        return $this;
    }

    /** 발신 번호. 정하지 않으면 설정의 sms.from 을 쓴다. */
    public function from(string $from): static
    {
        $this->from = preg_replace('/\D/', '', $from);

        return $this;
    }

    /** LMS·MMS 제목. */
    public function subject(string $subject): static
    {
        $this->subject = $subject;

        return $this;
    }

    /** 광고 메시지로 보낸다. (contentType=AD) */
    public function advertising(bool $advertising = true): static
    {
        $this->contentType = $advertising ? 'AD' : 'COMM';

        return $this;
    }

    public function countryCode(string $countryCode): static
    {
        $this->countryCode = $countryCode;

        return $this;
    }

    /** 이미 올린 MMS 첨부의 fileId. */
    public function fileId(string $fileId): static
    {
        $this->files[] = ['fileId' => $fileId];

        return $this;
    }

    /** MMS 첨부 이미지(jpg). 발송할 때 먼저 올린 뒤 fileId 로 바꿔 보낸다. */
    public function attach(string $name, string $contents): static
    {
        $this->files[] = ['name' => $name, 'contents' => $contents];

        return $this;
    }

    /**
     * 예약 발송.
     *
     * @param  string|\DateTimeInterface  $time  'Y-m-d H:i' 형식 문자열 또는 날짜 객체
     */
    public function reserve(string|\DateTimeInterface $time, string $timeZone = 'Asia/Seoul'): static
    {
        // 날짜 객체는 앱 시간대와 상관없이 예약 시간대 기준 시각으로 바꿔 보낸다.
        $this->reserveTime = $time instanceof \DateTimeInterface
            ? \DateTimeImmutable::createFromInterface($time)->setTimezone(new \DateTimeZone($timeZone))->format('Y-m-d H:i')
            : $time;
        $this->reserveTimeZone = $timeZone;

        return $this;
    }

    public function resolveType(): string
    {
        if ($this->type !== null) {
            return $this->type;
        }

        if ($this->files !== []) {
            return self::MMS;
        }

        if ($this->subject !== null || $this->longestContentBytes() > self::SMS_MAX_BYTES) {
            return self::LMS;
        }

        return self::SMS;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'type' => $this->resolveType(),
            'contentType' => $this->contentType,
            'countryCode' => $this->countryCode,
            'from' => $this->from,
            'subject' => $this->subject,
            'content' => $this->content,
            'messages' => $this->recipients,
            'files' => $this->files,
            'reserveTime' => $this->reserveTime,
            'reserveTimeZone' => $this->reserveTimeZone,
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    protected function longestContentBytes(): int
    {
        $contents = array_merge([$this->content], array_column($this->recipients, 'content'));

        return max(array_map([static::class, 'byteLength'], $contents));
    }

    /** 통신사가 세는 방식(EUC-KR: 한글 2바이트)으로 길이를 잰다. */
    public static function byteLength(string $text): int
    {
        $converted = @mb_convert_encoding($text, 'EUC-KR', 'UTF-8');

        return is_string($converted) ? strlen($converted) : mb_strwidth($text);
    }
}
