<?php

namespace Daworks\SimpleNEasyNotification\Support;

/**
 * 알림톡·브랜드 메시지 빌더가 함께 쓰는 부분.
 *
 * 두 API 모두 요청 수준 필드(채널·템플릿·예약)와 수신자별 messages[] 로 나뉜다.
 * 수신자별 공통 필드(내용·버튼·대체 발송)는 여기서 받고, to() 를 부를 때마다
 * 그 시점의 값으로 수신자 한 건을 만든다.
 */
abstract class KakaoMessage
{
    protected ?string $channelId = null;

    protected ?string $templateCode = null;

    protected ?string $reserveTime = null;

    protected ?string $reserveTimeZone = null;

    protected string $countryCode = '82';

    /** @var array<string, mixed> 모든 수신자에 공통으로 들어갈 messages[] 필드 */
    protected array $shared = [];

    /** @var array<int, array<string, mixed>> */
    protected array $recipients = [];

    /** 카카오톡 채널 아이디(plusFriendId). 정하지 않으면 설정값을 쓴다. */
    public function channel(string $channelId): static
    {
        $this->channelId = $channelId;

        return $this;
    }

    public function template(string $templateCode): static
    {
        $this->templateCode = $templateCode;

        return $this;
    }

    public function content(string $content): static
    {
        $this->shared['content'] = $content;

        return $this;
    }

    /**
     * 버튼을 더한다.
     *
     * @param  array<string, mixed>  $button  예: ['type' => 'WL', 'name' => '바로가기', 'linkMobile' => '...', 'linkPc' => '...']
     */
    public function button(array $button): static
    {
        $this->shared['buttons'][] = $button;

        return $this;
    }

    /** 웹 링크 버튼을 더한다. */
    public function linkButton(string $name, string $mobileUrl, ?string $pcUrl = null): static
    {
        return $this->button(array_filter([
            'type' => 'WL',
            'name' => $name,
            'linkMobile' => $mobileUrl,
            'linkPc' => $pcUrl,
        ]));
    }

    /**
     * 카카오톡으로 전달되지 않으면 SMS/LMS 로 대신 보낸다.
     *
     * @param  array<string, mixed>  $config  type(SMS|LMS), from, subject, content. 비우면 채널 설정을 따른다.
     */
    public function failover(array $config = [], bool $enabled = true): static
    {
        $this->shared['useSmsFailover'] = $enabled;

        if ($enabled && $config !== []) {
            $this->shared['failoverConfig'] = $config;
        } else {
            unset($this->shared['failoverConfig']);
        }

        return $this;
    }

    public function countryCode(string $countryCode): static
    {
        $this->countryCode = $countryCode;

        return $this;
    }

    /**
     * messages[] 에 그대로 넣을 필드를 더한다. 빌더 메서드가 없는 필드(이미지·커머스·캐러셀 등)를 쓸 때.
     *
     * @param  array<string, mixed>  $fields
     */
    public function with(array $fields): static
    {
        $this->shared = array_replace($this->shared, $fields);

        return $this;
    }

    /**
     * 수신자를 더한다. 그 시점까지 정한 내용·버튼에 $overrides 를 덮어 한 건을 만든다.
     *
     * @param  array<string, mixed>  $overrides  이 수신자에게만 적용할 필드
     */
    public function to(string $phone, array $overrides = []): static
    {
        $this->recipients[] = array_replace(
            ['countryCode' => $this->countryCode, 'to' => preg_replace('/\D/', '', $phone)],
            $this->shared,
            $overrides
        );

        return $this;
    }

    public function hasRecipients(): bool
    {
        return $this->recipients !== [];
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

    /**
     * 요청 수준 필드. 하위 클래스가 자기 필드를 더한다.
     *
     * @return array<string, mixed>
     */
    protected function requestFields(): array
    {
        return [
            'plusFriendId' => $this->channelId,
            'templateCode' => $this->templateCode,
            'reserveTime' => $this->reserveTime,
            'reserveTimeZone' => $this->reserveTimeZone,
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $payload = $this->requestFields();
        $payload['messages'] = $this->recipients;

        return array_filter($payload, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }
}
