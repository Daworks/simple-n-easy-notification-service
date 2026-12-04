<?php

namespace Daworks\SimpleNEasyNotification\Mail;

use Daworks\SimpleNEasyNotification\Exceptions\SensException;
use Daworks\SimpleNEasyNotification\Mail\Attachments\AttachmentUploader;
use Daworks\SimpleNEasyNotification\Package;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;

/**
 * 라라벨 메일 transport. config/mail.php 의 mailers 에 'transport' => 'ncloud' 로 등록해 쓴다.
 *
 * Symfony Email 을 SENS 메일 v2 발송 요청으로 바꾼다.
 *   - From → senderAddress / senderName
 *   - To·Cc·Bcc → recipients[].type TO·CC·BCC
 *   - HTML 본문을 보내고, 텍스트 본문만 있으면 줄바꿈을 살린 HTML 로 바꿔 보낸다.
 *   - 접수 응답의 requestId 를 SentMessage 의 메시지 아이디로 남긴다.
 *
 * API 에 해당 필드가 없어 전달되지 않는 것: Reply-To, 사용자 정의 헤더.
 * 아래 X-Sens-* 헤더는 발송 옵션으로만 읽고 메일에 실리지 않는다.
 *
 * 실패는 Symfony TransportException 으로 던진다. 그래야 failover 메일러가 다음
 * 메일러로 넘어간다. 원래 SensException 은 getPrevious() 로 꺼낼 수 있다.
 * 타임아웃 뒤에는 접수됐는지 알 수 없으므로 여기서 다시 보내지 않는다.
 */
class NcloudTransport extends AbstractTransport
{
    /** 값이 true 면 광고 메일로 보낸다. (제목에 광고 표기, 본문에 수신 거부 안내) */
    public const HEADER_ADVERTISING = 'X-Sens-Advertising';

    /** 예약 발송 일시. ISO 8601, 오프셋 포함 (예: 2026-12-24T09:00:00+09:00) */
    public const HEADER_RESERVATION = 'X-Sens-Reservation';

    /** 이미 등록해 둔 첨부 파일 아이디. 쉼표로 구분한다. */
    public const HEADER_ATTACH_FILE_IDS = 'X-Sens-Attach-File-Ids';

    public const MAX_FILE_BYTES = 10 * 1024 * 1024;

    public const MAX_TOTAL_BYTES = 20 * 1024 * 1024;

    public function __construct(
        protected MailClient $client,
        protected AttachmentUploader $uploader,
        protected bool $individual = false,
        ?EventDispatcherInterface $dispatcher = null,
        ?LoggerInterface $logger = null,
    ) {
        parent::__construct($dispatcher, $logger);
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());

        try {
            $payload = $this->payload($email);
            $response = $this->client->send($payload);
        } catch (SensException $e) {
            throw new TransportException($e->getMessage(), (int) $e->getCode(), $e);
        }

        if ($requestId = $response->requestId()) {
            $message->setMessageId($requestId);
        }
    }

    /**
     * 발송 요청 바디를 만든다.
     *
     * @return array<string, mixed>
     *
     * @throws SensException
     */
    public function payload(Email $email): array
    {
        $from = $email->getFrom()[0] ?? null;

        if (! $from instanceof Address) {
            throw new SensException('보내는 사람(From) 주소가 없습니다. config/mail.php 의 from 을 확인하세요.');
        }

        $recipients = array_merge(
            $this->recipients($email->getTo(), 'TO'),
            $this->recipients($email->getCc(), 'CC'),
            $this->recipients($email->getBcc(), 'BCC'),
        );

        $hasCopies = $email->getCc() !== [] || $email->getBcc() !== [];
        $advertising = $this->booleanHeader($email, self::HEADER_ADVERTISING);

        if ($advertising && $hasCopies) {
            throw new SensException('광고 메일에는 참조(CC)·숨은 참조(BCC)를 쓸 수 없습니다.');
        }

        // CC·BCC 는 개별 발송에서 쓸 수 없고, 광고 메일은 개별 발송에서만 쓸 수 있다.
        $individual = $hasCopies ? false : ($advertising ? true : $this->individual);

        $payload = [
            'senderAddress' => $from->getAddress(),
            'senderName' => $from->getName() !== '' ? $from->getName() : null,
            'title' => (string) $email->getSubject(),
            'body' => $this->body($email),
            'recipients' => $recipients,
            'individual' => $individual,
            'advertising' => $advertising,
            'reservationDateTime' => $this->textHeader($email, self::HEADER_RESERVATION),
            'attachFileIds' => array_merge($this->presetFileIds($email), $this->uploadAttachments($email)),
        ];

        return array_filter($payload, fn ($v) => $v !== null && $v !== []);
    }

    public function __toString(): string
    {
        return Package::MAIL_TRANSPORT;
    }

    /**
     * @param  Address[]  $addresses
     * @return array<int, array<string, string>>
     */
    protected function recipients(array $addresses, string $type): array
    {
        return array_map(fn (Address $address) => array_filter([
            'address' => $address->getAddress(),
            'name' => $address->getName(),
            'type' => $type,
        ], fn ($v) => $v !== ''), $addresses);
    }

    protected function body(Email $email): string
    {
        $html = $this->stringify($email->getHtmlBody());

        if ($html !== '') {
            return $html;
        }

        // API 본문은 HTML 로 렌더링되므로 텍스트 메일의 줄바꿈이 사라지지 않게 바꾼다.
        return nl2br(htmlspecialchars($this->stringify($email->getTextBody()), ENT_QUOTES, 'UTF-8'), false);
    }

    /**
     * @return string[]
     */
    protected function uploadAttachments(Email $email): array
    {
        $ids = [];
        $total = 0;

        foreach ($email->getAttachments() as $attachment) {
            $name = $attachment->getFilename() ?? 'attachment';
            $contents = $attachment->getBody();
            $size = strlen($contents);
            $total += $size;

            if ($size > self::MAX_FILE_BYTES) {
                throw new SensException(sprintf('첨부 파일(%s)이 10MB 를 넘습니다.', $name));
            }

            if ($total > self::MAX_TOTAL_BYTES) {
                throw new SensException('첨부 파일 합계가 20MB 를 넘습니다.');
            }

            $ids[] = $this->uploader->upload(
                $name,
                $contents,
                $attachment->getMediaType().'/'.$attachment->getMediaSubtype()
            );
        }

        return $ids;
    }

    /** @return string[] */
    protected function presetFileIds(Email $email): array
    {
        $value = $this->textHeader($email, self::HEADER_ATTACH_FILE_IDS);

        return $value === null ? [] : array_values(array_filter(array_map('trim', explode(',', $value))));
    }

    protected function textHeader(Email $email, string $name): ?string
    {
        $header = $email->getHeaders()->get($name);

        if ($header === null) {
            return null;
        }

        $value = trim($header->getBodyAsString());

        return $value === '' ? null : $value;
    }

    protected function booleanHeader(Email $email, string $name): bool
    {
        return filter_var($this->textHeader($email, $name), FILTER_VALIDATE_BOOLEAN);
    }

    /** @param  resource|string|null  $body */
    protected function stringify(mixed $body): string
    {
        if (is_resource($body)) {
            $contents = stream_get_contents($body);

            return $contents === false ? '' : $contents;
        }

        return (string) $body;
    }
}
