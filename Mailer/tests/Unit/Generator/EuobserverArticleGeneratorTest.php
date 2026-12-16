<?php
declare(strict_types=1);

namespace Tests\Unit\Generator;

use Nette\Database\Table\Selection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Remp\Mailer\Models\Generators\EmbedParser;
use Remp\Mailer\Models\Generators\Euobserver\ArticleGenerator;
use Remp\Mailer\Models\Generators\EuobserverArticleLocker;
use Remp\MailerModule\Models\ContentGenerator\Engine\EngineFactory;
use Remp\MailerModule\Models\PageMeta\Content\ContentInterface;
use Remp\MailerModule\Models\PageMeta\Meta;
use Remp\MailerModule\Repositories\ActiveRow;
use Remp\MailerModule\Repositories\SourceTemplatesRepository;

class EuobserverArticleGeneratorTest extends TestCase
{
    private const string CTA_SNIPPET = "{{ include('eo-button-red'";

    private const string NN_LOCK = <<<HTML
        <!-- wp:nn/lock -->
        <div id="p_lock__hard" class="wp-block-nn-lock p_lock p_lock__hard"></div>
        <!-- /wp:nn/lock -->
        HTML;

    private const string EO_LOCK = <<<HTML
        <!-- wp:eo/lock -->
        <div id="lock" class="wp-block-eo-lock"></div>
        <!-- /wp:eo/lock -->
        HTML;

    private static function articleHtml(string $lock): string
    {
        return <<<HTML
            <!-- wp:paragraph --><p>BEFORE-LOCK</p><!-- /wp:paragraph -->
            {$lock}
            <!-- wp:paragraph --><p>AFTER-LOCK</p><!-- /wp:paragraph -->
            HTML;
    }

    public static function lockBlockProvider(): array
    {
        return [
            'NnLock_ShouldCutLockedVariant' => [self::NN_LOCK],
            'EoLock_ShouldCutLockedVariant' => [self::EO_LOCK],
        ];
    }

    private function process(
        bool $lockingEnabled,
        string $articleHtml,
        ?EmbedParser $embedParser = null,
        ?ContentInterface $content = null,
    ): array {
        $sourceTemplateRepository = $this->createConfiguredStub(SourceTemplatesRepository::class, [
            'find' => new ActiveRow([
                'content_html' => '{{ html|raw }}',
                'content_text' => '{{ text|raw }}',
            ], $this->createStub(Selection::class)),
        ]);

        $generator = new ArticleGenerator(
            $sourceTemplateRepository,
            $content ?? $this->createStub(ContentInterface::class),
            $embedParser ?? $this->createStub(EmbedParser::class),
            $GLOBALS['container']->getByType(EngineFactory::class),
            new EuobserverArticleLocker(),
            $lockingEnabled,
        );

        return $generator->process([
            'source_template_id' => 1,
            'article_html' => $articleHtml,
            'title' => 'This week',
            'url' => 'https://euobserver.com/newsletter/agenda/1/',
            'editor' => 'Editor',
        ]);
    }

    #[DataProvider('lockBlockProvider')]
    public function testLockedVariantCutAtLockBlock(string $lock): void
    {
        $output = $this->process(true, self::articleHtml($lock));

        self::assertStringContainsString('BEFORE-LOCK', $output['htmlContent']);
        self::assertStringContainsString('AFTER-LOCK', $output['htmlContent']);
        self::assertStringNotContainsString(self::CTA_SNIPPET, $output['htmlContent']);
        self::assertStringNotContainsString('wp:', $output['htmlContent']);
        self::assertStringNotContainsString('wp-block-', $output['htmlContent']); // no leftover lock div

        self::assertStringContainsString('BEFORE-LOCK', $output['lockedHtmlContent']);
        self::assertStringNotContainsString('AFTER-LOCK', $output['lockedHtmlContent']);
        self::assertStringContainsString(self::CTA_SNIPPET, $output['lockedHtmlContent']);
        self::assertStringNotContainsString('wp:', $output['lockedHtmlContent']);

        self::assertStringNotContainsString('AFTER-LOCK', $output['lockedTextContent']);
        self::assertStringContainsString(self::CTA_SNIPPET, $output['lockedTextContent']);
    }

    public function testMissingLockBlockSendsFullContentToNonSubscribers(): void
    {
        $output = $this->process(true, self::articleHtml(''));

        self::assertStringContainsString('AFTER-LOCK', $output['lockedHtmlContent']);
        self::assertStringNotContainsString(self::CTA_SNIPPET, $output['lockedHtmlContent']); // no lock snippet if there's no lock
    }

    public function testLockingDisabledEmitsNoLockedVariant(): void
    {
        $output = $this->process(false, self::articleHtml(self::NN_LOCK));

        self::assertStringContainsString('AFTER-LOCK', $output['htmlContent']);
        self::assertArrayNotHasKey('lockedHtmlContent', $output);
        self::assertArrayNotHasKey('lockedTextContent', $output);
    }

    public static function linkBlockProvider(): array
    {
        return [
            'EoLink_ShouldRenderArticleCard' => ['<!-- wp:eo/link {"id":210923} /-->'],
            'NnLink_ShouldRenderArticleCard' => ['<!-- wp:nn/link {"postId":210923} /-->'],
        ];
    }

    #[DataProvider('linkBlockProvider')]
    public function testLinkBlockBecomesArticleCard(string $linkBlock): void
    {
        $content = $this->createMock(ContentInterface::class);
        $content->expects($this->once())
            ->method('fetchUrlMeta')
            ->with('https://euobserver.com/210923/')
            ->willReturn(new Meta('LINKED-TITLE', null, 'https://example.com/linked.jpg'));

        $output = $this->process(false, <<<HTML
            <!-- wp:paragraph --><p>BEFORE-LINK</p><!-- /wp:paragraph -->
            {$linkBlock}
            <!-- wp:paragraph --><p>AFTER-LINK</p><!-- /wp:paragraph -->
            HTML, null, $content);

        self::assertStringContainsString('LINKED-TITLE', $output['htmlContent']);
        self::assertStringContainsString('href="https://euobserver.com/210923/"', $output['htmlContent']);
        self::assertStringContainsString('src="https://example.com/linked.jpg"', $output['htmlContent']);
        self::assertStringNotContainsString('wp:', $output['htmlContent']);
        self::assertSame([], $output['errors']);
    }

    public function testEmbedWithPosterIsReplacedByPoster(): void
    {
        $embedParser = $this->createMock(EmbedParser::class);
        $embedParser->expects($this->never())->method('parse');

        $output = $this->process(false, <<<HTML
            <!-- wp:embed {"url":"https://public.flourish.studio/visualisation/30337987/","providerNameSlug":"flourish","poster":"https://public.flourish.studio/visualisation/30337987/thumbnail"} -->
            <figure class="wp-block-embed is-provider-flourish"><div class="wp-block-embed__wrapper">
            https://public.flourish.studio/visualisation/30337987/
            </div></figure>
            <!-- /wp:embed -->
            HTML, $embedParser);

        self::assertStringContainsString('src="https://public.flourish.studio/visualisation/30337987/thumbnail"', $output['htmlContent']);
        self::assertStringContainsString('href="https://public.flourish.studio/visualisation/30337987/"', $output['htmlContent']);
    }

    public function testEmbedWithoutPosterIsResolved(): void
    {
        $embedParser = $this->createMock(EmbedParser::class);
        $embedParser->expects($this->once())
            ->method('parse')
            // The embed rule captures the surrounding whitespace too, parse() trims it.
            ->with($this->callback(static fn(string $link): bool => trim($link) === 'https://www.youtube.com/watch?v=abc'))
            ->willReturn('RESOLVED-EMBED');

        $output = $this->process(false, <<<HTML
            <!-- wp:embed {"url":"https://www.youtube.com/watch?v=abc","providerNameSlug":"youtube"} -->
            <figure class="wp-block-embed is-provider-youtube"><div class="wp-block-embed__wrapper">
            https://www.youtube.com/watch?v=abc
            </div></figure>
            <!-- /wp:embed -->
            HTML, $embedParser);

        self::assertStringContainsString('RESOLVED-EMBED', $output['htmlContent']);
    }
}
