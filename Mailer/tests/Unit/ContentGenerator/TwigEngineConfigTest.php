<?php
declare(strict_types=1);

namespace Tests\Unit\ContentGenerator;

use PHPUnit\Framework\TestCase;
use Remp\Mailer\Models\PageMeta\RespektMeta;
use Remp\MailerModule\Models\ContentGenerator\Engine\EngineFactory;

class TwigEngineConfigTest extends TestCase
{
    public function testConfiguredEngineAllowsRespektMetaProperties(): void
    {
        $twigEngine = $GLOBALS['container']->getByType(EngineFactory::class)->engine();
        $article = new RespektMeta(
            type: 'article',
            subtitle: 'Example subtitle',
            firstParagraph: 'Example first paragraph',
            firstContentPartType: 'paragraph',
            fullContent: 'Example full content',
            unlockedContent: 'Example unlocked content',
            imageTitle: 'Example image title',
            subject: 'Example subject',
        );

        $output = $twigEngine->render(
            '{{ article.type }}|{{ article.subtitle }}|{{ article.firstParagraph }}|'
            . '{{ article.firstContentPartType }}|{{ article.fullContent }}|{{ article.unlockedContent }}|'
            . '{{ article.imageTitle }}|{{ article.subject }}',
            ['article' => $article],
        );

        $this->assertSame(
            'article|Example subtitle|Example first paragraph|paragraph|Example full content|'
            . 'Example unlocked content|Example image title|Example subject',
            $output,
        );
    }
}
