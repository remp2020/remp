<?php
declare(strict_types=1);

namespace Remp\MailerModule\Models\Mailer;

use RuntimeException;

class AttachmentAllowList
{
    private array $directories = [];

    private array $domains = [];

    public function allowDirectory(string $directory): void
    {
        $this->directories[] = $directory;
    }

    public function allowDomain(string $domain): void
    {
        $this->domains[] = strtolower($domain);
    }

    public function isUrl(string $file): bool
    {
        $scheme = strtolower((string) parse_url($file, PHP_URL_SCHEME));
        return $scheme === 'http' || $scheme === 'https';
    }

    /**
     * Local files only; URLs and stream wrappers are never allowed.
     *
     * @return string|null real path of the file, or null if the file is not in an allowed directory
     */
    public function resolveAllowedFile(string $file): ?string
    {
        if (str_contains($file, "\0")) {
            return null;
        }

        $realFile = realpath($file);
        if ($realFile === false || !is_file($realFile)) {
            return null;
        }

        foreach ($this->directories as $directory) {
            $realDirectory = realpath($directory);
            if ($realDirectory === false) {
                throw new RuntimeException("Allowed attachment directory [{$directory}] does not exist.");
            }
            if (str_starts_with($realFile, rtrim($realDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
                return $realFile;
            }
        }

        return null;
    }

    /**
     * HTTP and HTTPS links only. The host has to match an allowed domain exactly, subdomains are not allowed.
     * The address the host resolves to is not checked.
     */
    public function isUrlAllowed(string $url): bool
    {
        if (!$this->isUrl($url)) {
            return false;
        }

        // parse_url() reads the host as the HTTP stream wrapper does; Nette\Http\Url decodes it and could differ.
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return in_array($host, $this->domains, true);
    }
}
