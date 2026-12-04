<?php

return [

    /*
    |--------------------------------------------------------------------------
    | 인증키
    |--------------------------------------------------------------------------
    |
    | 네이버 클라우드 플랫폼 > 마이페이지 > 인증키 관리에서 발급한 Access Key 와
    | Secret Key. SMS·알림톡·브랜드 메시지·메일이 모두 이 키를 함께 쓴다.
    |
    */

    'access_key' => env('NCLOUD_ACCESS_KEY'),

    'secret_key' => env('NCLOUD_SECRET_KEY'),

    /*
    |--------------------------------------------------------------------------
    | API 호스트
    |--------------------------------------------------------------------------
    |
    | 공공기관용·금융용 환경을 쓸 때만 바꾼다.
    |
    */

    'base_url' => env('SENS_BASE_URL', 'https://sens.apigw.ntruss.com'),

    /*
    |--------------------------------------------------------------------------
    | HTTP 타임아웃 (초)
    |--------------------------------------------------------------------------
    |
    | 상한이 없으면 응답이 늦을 때 호출한 쪽(큐 워커 등)이 한없이 붙들린다.
    |
    */

    'http' => [
        'connect_timeout' => env('SENS_HTTP_CONNECT_TIMEOUT', 5),
        'timeout' => env('SENS_HTTP_TIMEOUT', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | SMS · LMS · MMS
    |--------------------------------------------------------------------------
    |
    | service_id: SENS 프로젝트의 SMS 서비스 ID (ncp:sms:kr:...)
    | from: 콘솔에 등록한 발신 번호. 메시지에서 따로 정하지 않으면 이 번호를 쓴다.
    |
    */

    'sms' => [
        'service_id' => env('SENS_SMS_SERVICE_ID'),
        'from' => env('SENS_SMS_FROM'),
    ],

    /*
    |--------------------------------------------------------------------------
    | 카카오 알림톡
    |--------------------------------------------------------------------------
    |
    | service_id: SENS 프로젝트의 Biz Message 서비스 ID (ncp:kkobizmsg:kr:...)
    | channel_id: 카카오톡 채널 아이디 (@로 시작, plusFriendId)
    |
    */

    'alimtalk' => [
        'service_id' => env('SENS_BIZ_SERVICE_ID'),
        'channel_id' => env('SENS_KAKAO_CHANNEL_ID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | 카카오 브랜드 메시지
    |--------------------------------------------------------------------------
    |
    | 알림톡과 같은 Biz Message 서비스 ID 를 쓴다. 다른 프로젝트나 채널을
    | 쓸 때만 따로 지정한다.
    |
    */

    'brand_message' => [
        'service_id' => env('SENS_BRAND_SERVICE_ID', env('SENS_BIZ_SERVICE_ID')),
        'channel_id' => env('SENS_BRAND_CHANNEL_ID', env('SENS_KAKAO_CHANNEL_ID')),
    ],

    /*
    |--------------------------------------------------------------------------
    | 메일
    |--------------------------------------------------------------------------
    |
    | service_id: SENS 프로젝트의 Mail 서비스 ID (ncp:mail:kr:...)
    |
    | individual: 받는 사람이 여럿일 때 수신자마다 따로 보낼지 여부.
    |   false 면 일반 메일처럼 한 통에 함께 담아 서로의 주소가 보인다.
    |   참조(CC)·숨은 참조(BCC)가 있으면 이 값과 관계없이 false 로 보낸다.
    |
    | lang: API 오류 메시지 언어 (ko-KR, en-US, ja-JP)
    |
    | attachments: 첨부 파일 처리 방식. SENS 메일 v2 API 에는 첨부 업로드 API 가 없다.
    |   legacy — (기본값) 첨부마다 예전 Cloud Outbound Mailer 파일 API(/api/v1/files)로
    |            올리고, 받은 fileId 를 v2 발송의 attachFileIds 에 넣는다.
    |            Cloud Outbound Mailer 에서 이관된 프로젝트에서만, 이관 후
    |            12개월 동안 쓸 수 있다. 이관 프로젝트가 아니면 업로드가 실패해
    |            발송하지 않고 예외를 던진다.
    |   reject — 첨부가 있으면 API 를 부르지 않고 바로 예외를 던진다.
    |
    | legacy_upload_attempts: legacy 업로드가 응답을 받지 못했을 때(연결 실패·
    |   타임아웃) 몇 번까지 올려 볼지. 4xx·5xx 응답은 다시 시도하지 않는다.
    |
    */

    'mail' => [
        'service_id' => env('SENS_MAIL_SERVICE_ID'),
        'individual' => env('SENS_MAIL_INDIVIDUAL', false),
        'lang' => env('SENS_MAIL_LANG', 'ko-KR'),
        'attachments' => env('SENS_MAIL_ATTACHMENTS', 'legacy'),
        'legacy_file_url' => env('SENS_MAIL_LEGACY_FILE_URL', 'https://mail.apigw.ntruss.com/api/v1/files'),
        'legacy_upload_attempts' => env('SENS_MAIL_LEGACY_UPLOAD_ATTEMPTS', 3),
    ],

];
