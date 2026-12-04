<?php

namespace Daworks\SimpleNEasyNotification\AlimTalk;

use Daworks\SimpleNEasyNotification\Support\KakaoMessage;

/**
 * 알림톡 메시지 빌더. 내용은 검수받은 템플릿과 글자 하나까지 같아야 한다.
 *
 *     AlimTalkMessage::create('ORDER_DONE')
 *         ->content("홍길동님, 주문이 완료되었습니다.")
 *         ->linkButton('주문 확인', 'https://example.com/orders/1')
 *         ->to('01012345678');
 */
class AlimTalkMessage extends KakaoMessage
{
    public function __construct(?string $templateCode = null)
    {
        $this->templateCode = $templateCode;
    }

    public static function create(?string $templateCode = null): static
    {
        return new static($templateCode);
    }

    /** 강조 표기형 템플릿의 제목. */
    public function title(string $title): static
    {
        $this->shared['title'] = $title;

        return $this;
    }

    /** 아이템 리스트형 템플릿의 헤더. */
    public function header(string $headerContent): static
    {
        $this->shared['headerContent'] = $headerContent;

        return $this;
    }
}
