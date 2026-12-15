<?php
declare(strict_types=1);

namespace Remp\Mailer\Models\PageMeta\Transport;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Uri;
use Nette\Utils\Json;
use Remp\MailerModule\Models\PageMeta\Transport\TransportInterface;
use Tracy\Debugger;
use Tracy\ILogger;

class RespektApiTransport implements TransportInterface
{
    private const ARTICLE_FIELDS = <<<'GRAPHQL'
    title
    authors {author {name}}
    coverPhoto {image {url width height title author {name}} title}
    categories {category {id name}}
    publishAt
    subtitle {parts {json order}}
    newsletterSubject
    audio {audio {duration isAiAudio}}
    content {
      parts {
        json
        order
        references {id type target {type externalTarget internalTarget {url article {title}}} image { title image { url title author {name} } }}
      }
    }
GRAPHQL;

    public function __construct(
        private readonly string $respektContentUrl,
        private readonly string $respektContentToken,
    ) {
    }

    public function getContent(string $url): ?string
    {
        $uri = new Uri($url);
        $contentPath = trim($uri->getPath(), '/');

        $fields = self::ARTICLE_FIELDS;
        $query = <<<GRAPHQL
query GetArticleForMailer(\$articleUrl: String) {
  getArticle(by: { url: { url: \$articleUrl } }) {
{$fields}
  }
}
GRAPHQL;

        return $this->query($query, ['articleUrl' => $contentPath]);
    }

    public function getContentById(string $id): ?string
    {
        $fields = self::ARTICLE_FIELDS;
        $query = <<<GRAPHQL
query GetArticleByIdForMailer(\$articleId: UUID) {
  getArticle(by: { id: \$articleId }) {
{$fields}
  }
}
GRAPHQL;

        return $this->query($query, ['articleId' => $id]);
    }

    public function resolveRedirects(string $url): ?string
    {
        $uri = new Uri($url);
        $contentPath = trim($uri->getPath(), '/');

        $client = new Client();
        try {
            $query = <<<'GRAPHQL'
query GetRedirectUrlForMailer($articleUrl: String) {
  getUrl(by: { url: $articleUrl}) {
    redirectType
    target {
      internalTarget {
        url
      }
    }
  }
}
GRAPHQL;

            $response = $client->post($this->respektContentUrl, [
                'headers' => ['Authorization' => 'Bearer ' . $this->respektContentToken],
                'json' => [
                    'query' => $query,
                    'variables' => [
                        'articleUrl' => $contentPath
                    ]
                ]
            ]);
        } catch (GuzzleException $e) {
            Debugger::log($e->getMessage(), ILogger::ERROR);
            return null;
        }

        $response = $response->getBody()->getContents();
        $json = Json::decode($response);

        $path = $json->data->getUrl->target->internalTarget->url ?? null;
        if (!$path) {
            return null;
        }

        $resolvedUrl = new Uri($url);
        $resolvedUrl = $resolvedUrl->withPath($path);
        return (string) $resolvedUrl;
    }

    private function query(string $query, array $variables): ?string
    {
        $client = new Client();
        try {
            $response = $client->post($this->respektContentUrl, [
                'headers' => ['Authorization' => 'Bearer ' . $this->respektContentToken],
                'json' => [
                    'query' => $query,
                    'variables' => $variables,
                ]
            ]);
        } catch (ClientException $e) {
            Debugger::log($e->getMessage() . ': ' . $e->getResponse()->getBody()->getContents(), ILogger::ERROR);
            return null;
        } catch (GuzzleException $e) {
            Debugger::log($e->getMessage(), ILogger::ERROR);
            return null;
        }

        return $response->getBody()->getContents();
    }
}
