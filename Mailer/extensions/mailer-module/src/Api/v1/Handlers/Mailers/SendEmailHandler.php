<?php
declare(strict_types=1);

namespace Remp\MailerModule\Api\v1\Handlers\Mailers;

use Nette\Http\IResponse;
use Remp\MailerModule\Api\JsonValidationTrait;
use Remp\MailerModule\Hermes\RedisDriver;
use Remp\MailerModule\Models\Mailer\AttachmentAllowList;
use Remp\MailerModule\Repositories\LogsRepository;
use Remp\MailerModule\Repositories\TemplatesRepository;
use Remp\MailerModule\Repositories\UserSubscriptionsRepository;
use Tomaj\Hermes\Emitter;
use Tomaj\Hermes\Message;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Params\RawInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

class SendEmailHandler extends BaseHandler
{
    use JsonValidationTrait;

    private $templatesRepository;

    private $userSubscriptionsRepository;

    private $logsRepository;

    private $hermesEmitter;

    private $attachmentAllowList;

    public function __construct(
        TemplatesRepository $templatesRepository,
        UserSubscriptionsRepository $userSubscriptionsRepository,
        LogsRepository $logsRepository,
        Emitter $hermesEmitter,
        AttachmentAllowList $attachmentAllowList
    ) {
        parent::__construct();
        $this->templatesRepository = $templatesRepository;
        $this->userSubscriptionsRepository = $userSubscriptionsRepository;
        $this->logsRepository = $logsRepository;
        $this->hermesEmitter = $hermesEmitter;
        $this->attachmentAllowList = $attachmentAllowList;
    }

    public function params(): array
    {
        return [
            new RawInputParam('raw')
        ];
    }

    public function handle(array $params): ResponseInterface
    {
        $payload = $this->validateInput($params['raw'], __DIR__ . '/email.schema.json');
        if ($this->hasErrorResponse()) {
            return $this->getErrorResponse();
        }

        $mailTemplate = $this->templatesRepository->getByCode($payload['mail_template_code']);
        if (!$mailTemplate) {
            return new JsonApiResponse(IResponse::S404_NotFound, ['status' => 'error', 'message' => "Template with code [{$payload['mail_template_code']}] doesn't exist."]);
        }
        $isUnsubscribed = $this->userSubscriptionsRepository->isEmailUnsubscribed($payload['email'], $mailTemplate->mail_type_id);
        if ($isUnsubscribed) {
            return new JsonApiResponse(IResponse::S200_OK, ['status' => 'ok', 'message' => "Email was not sent, user is unsubscribed from the mail type."]);
        }
        if (isset($payload['context'])) {
            $alreadySent = $this->logsRepository->alreadySentContext($payload['email'], $payload['context']);
            if ($alreadySent) {
                return new JsonApiResponse(IResponse::S200_OK, ['status' => 'ok', 'message' => "Email was not sent, provided context was already sent before."]);
            }
        }
        $withoutRedirects = stream_context_create(['http' => ['max_redirects' => 0]]);
        foreach ($payload['attachments'] ?? [] as $i => $attachment) {
            if (isset($attachment['content'])) {
                continue;
            }
            $file = $attachment['file'];
            if ($this->attachmentAllowList->isUrl($file)) {
                if (!$this->attachmentAllowList->isUrlAllowed($file)) {
                    return new JsonApiResponse(IResponse::S400_BadRequest, ['status' => 'error', 'message' => "Attachment link [{$file}] is not on an allowed attachment domain and content was not provided. Allow the domain with [allowDomain] in the [attachmentAllowList] service or send the attachment in [content]."]);
                }
                $source = $file;
            } else {
                $source = $this->attachmentAllowList->resolveAllowedFile($file);
                if ($source === null) {
                    return new JsonApiResponse(IResponse::S400_BadRequest, ['status' => 'error', 'message' => "Attachment file [{$file}] is not in an allowed attachment directory and content was not provided. Allow the directory with [allowDirectory] in the [attachmentAllowList] service or send the attachment in [content]."]);
                }
            }
            $content = @file_get_contents($source, context: $withoutRedirects);
            if ($content === false) {
                return new JsonApiResponse(IResponse::S400_BadRequest, ['status' => 'error', 'message' => "Attachment file [{$file}] can't be read and content was not provided."]);
            }
            $payload['attachments'][$i]['content'] = base64_encode($content);
        }

        if (isset($payload['schedule_at'])) {
            $executeAt = strtotime($payload['schedule_at']);
        } else {
            $executeAt = null;
        }

        $this->hermesEmitter->emit(new Message('send-email', [
            'mail_template_code' => $mailTemplate->code,
            'email' => $payload['email'],
            'params' => $payload['params'] ?? [],
            'context' => $payload['context'] ?? null,
            'attachments' => $payload['attachments'] ?? [],
            'locale' => $payload['locale'] ?? null,
        ], null, null, $executeAt), RedisDriver::PRIORITY_HIGH);

        return new JsonApiResponse(IResponse::S202_Accepted, ['status' => 'ok', 'message' => "Email was scheduled to be sent."]);
    }
}
