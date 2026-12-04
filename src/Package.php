<?php

namespace Daworks\SimpleNEasyNotification;

/**
 * 패키지 이름에 묶인 식별자를 한곳에 모은다.
 *
 * 설정 키·컨테이너 바인딩 이름을 바꿔야 하면 여기만 고치면 된다.
 */
final class Package
{
    /** config('simple-n-easy-notification...') 의 최상위 키이자 설정 파일 이름. */
    public const CONFIG = 'simple-n-easy-notification';

    /** 파사드가 가리키는 컨테이너 바인딩 이름. */
    public const BINDING = 'simple-n-easy-notification';

    /** config/mail.php 의 transport 이름. */
    public const MAIL_TRANSPORT = 'ncloud';

    /** 알림 채널 짧은 이름. via() 에서 클래스 이름 대신 쓸 수 있다. */
    public const CHANNEL_SMS = 'sens-sms';

    public const CHANNEL_ALIMTALK = 'sens-alimtalk';

    public const CHANNEL_BRAND_MESSAGE = 'sens-brand-message';
}
