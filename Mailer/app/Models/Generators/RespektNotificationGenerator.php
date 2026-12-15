<?php
declare(strict_types=1);

namespace Remp\Mailer\Models\Generators;

use Nette\Application\UI\Form;
use Nette\Utils\ArrayHash;
use Nette\Utils\Json;
use Remp\Mailer\Models\PageMeta\Content\RespektContent;
use Remp\MailerModule\Models\ContentGenerator\Engine\EngineFactory;
use Remp\MailerModule\Models\Generators\IGenerator;
use Remp\MailerModule\Repositories\SourceTemplatesRepository;
use Tomaj\NetteApi\Params\PostInputParam;

final class RespektNotificationGenerator implements IGenerator
{
    public $onSubmit;

    public function __construct(
        private readonly RespektContent $content,
        private readonly EngineFactory $engineFactory,
        private readonly SourceTemplatesRepository $sourceTemplatesRepository,
    ) {
    }

    public function generateForm(Form $form): void
    {
        $form->onSuccess[] = [$this, 'formSucceeded'];
    }

    public function formSucceeded(Form $form, ArrayHash $values): void
    {
    }

    public function onSubmit(callable $onSubmit): void
    {
        $this->onSubmit = $onSubmit;
    }

    public function getWidgets(): array
    {
        return [];
    }

    public function apiParams(): array
    {
        return [
            (new PostInputParam('source_template_code'))->setRequired(),
            (new PostInputParam('article_id'))->setRequired(),
            (new PostInputParam('post_json'))->setRequired(),
            (new PostInputParam('author_json')),
            (new PostInputParam('category_json')),
        ];
    }

    public function process(array $input): array
    {
        $engine = $this->engineFactory->engine();
        $sourceTemplate = $this->sourceTemplatesRepository->findBy('code', $input['source_template_code']);

        $errors = [];
        $article = $this->content->fetchMetaById($input['article_id']);
        if (!$article) {
            $errors[] = $input['article_id'];
        }

        $params = array_filter([
            'article' => $article,
            'post' => Json::decode($input['post_json']),
            'author' => Json::decode($input['author_json'] ?? 'null'),
            'category' => Json::decode($input['category_json'] ?? 'null'),
        ]);

        return [
            'htmlContent' => $engine->render($sourceTemplate->content_html, $params),
            'textContent' => $engine->render($sourceTemplate->content_text, $params),
            'errors' => $errors,
        ];
    }

    public function preprocessParameters($data): ?ArrayHash
    {
        return null;
    }
}
