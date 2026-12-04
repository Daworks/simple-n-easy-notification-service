<?php

namespace Daworks\SimpleNEasyNotification\BrandMessage;

use Daworks\SimpleNEasyNotification\Support\KakaoMessage;

/**
 * 카카오 브랜드 메시지 빌더.
 *
 * 자유형(내용을 직접 채움)과 기본형(콘솔 템플릿 + 변수) 두 방식이 있다.
 *
 *     // 자유형 텍스트
 *     BrandMessage::create()->content('12월 혜택 안내')->linkButton('보러 가기', 'https://...')->to('01012345678');
 *
 *     // 기본형(템플릿)
 *     BrandMessage::create(BrandMessage::IMAGE)->template('TPL001')->to('01012345678', ['templateParameters' => ['이름' => '홍길동']]);
 *
 * 야간(20:50~익일 08:00)에는 발송할 수 없다.
 */
class BrandMessage extends KakaoMessage
{
    public const TEXT = 'TEXT';

    public const IMAGE = 'IMAGE';

    public const WIDE_IMAGE = 'WIDE_IMAGE';

    public const WIDE_ITEM_LIST = 'WIDE_ITEM_LIST';

    public const COMMERCE = 'COMMERCE';

    public const CAROUSEL_COMMERCE = 'CAROUSEL_COMMERCE';

    public const CAROUSEL_FEED = 'CAROUSEL_FEED';

    public const PREMIUM_VIDEO = 'PREMIUM_VIDEO';

    /** 광고성 정보 수신 동의 유저 */
    public const TARGET_M = 'M';

    /** 광고성 정보 수신 동의 유저 중 채널 친구 제외 */
    public const TARGET_N = 'N';

    /** 광고성 정보 수신 동의 유저이면서 채널 친구 (기본값) */
    public const TARGET_I = 'I';

    protected ?string $targeting = null;

    protected ?bool $adult = null;

    public function __construct(protected string $messageType = self::TEXT)
    {
    }

    public static function create(string $messageType = self::TEXT): static
    {
        return new static($messageType);
    }

    public function type(string $messageType): static
    {
        $this->messageType = strtoupper($messageType);

        return $this;
    }

    /** 타겟팅 코드: M, N, I */
    public function targeting(string $code): static
    {
        $this->targeting = strtoupper($code);

        return $this;
    }

    /** 성인 대상 메시지로 표시한다. */
    public function adult(bool $adult = true): static
    {
        $this->adult = $adult;

        return $this;
    }

    /**
     * 이미지. 이미지 업로드 API 로 받은 imageId 와 imageUrl 을 넣는다.
     */
    public function image(string $imageId, string $imageLink): static
    {
        $this->shared['image'] = ['imageId' => $imageId, 'imageLink' => $imageLink];

        return $this;
    }

    /**
     * 쿠폰.
     *
     * @param  array<string, string>  $links  linkMobile, linkPc, schemeAndroid, schemeIos
     */
    public function coupon(string $title, string $description, array $links): static
    {
        $this->shared['coupon'] = ['title' => $title, 'description' => $description] + $links;

        return $this;
    }

    /**
     * 기본형(템플릿) 발송의 변수. to() 의 $overrides 로 수신자마다 줄 수도 있다.
     *
     * @param  array<string, string>  $parameters  예: ['할인금액' => '10000']  (#{할인금액})
     */
    public function parameters(array $parameters): static
    {
        $this->shared['templateParameters'] = $parameters;

        return $this;
    }

    protected function requestFields(): array
    {
        return parent::requestFields() + [
            'messageType' => $this->messageType,
            'targeting' => $this->targeting,
            'isAdult' => $this->adult,
        ];
    }
}
