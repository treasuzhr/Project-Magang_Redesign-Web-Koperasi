<?php

namespace App;

use App\Models\Berita;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use JsonException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class AdminNews
{
    public function sanitize(string $html): string
    {
        $config = (new HtmlSanitizerConfig)
            ->withMaxInputLength(800000)
            ->allowRelativeLinks()
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeMedias()
            ->allowMediaSchemes(['http', 'https'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer');
        foreach (['p', 'h2', 'h3', 'ul', 'ol', 'li', 'strong', 'em', 'br', 'blockquote'] as $tag) {
            $config = $config->allowElement($tag);
        }
        $config = $config
            ->allowElement('a', ['href', 'title', 'target'])
            ->allowElement('img', ['src', 'alt']);

        return (new HtmlSanitizer($config))->sanitize($html);
    }

    public function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $baseSlug = Str::slug($title) ?: 'berita';
        $slug = $baseSlug;
        $suffix = 2;

        while (Berita::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        return $slug;
    }

    public function storedContent(Berita $record): mixed
    {
        $content = $record->isi;

        if ($content !== null) {
            return $content;
        }

        $rawContent = $record->getRawOriginal('isi');

        if (! is_string($rawContent)) {
            return $content;
        }

        try {
            return json_decode($rawContent, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $rawContent;
        }
    }

    public function publicHtml(mixed $content): ?string
    {
        if (is_string($content)) {
            if (preg_match('/<\s*\/?\s*[a-z][^>]*>/i', $content) === 1) {
                return $this->sanitize($content);
            }

            $paragraphs = preg_split('/(?:\r\n|\r|\n){2,}/', trim($content), -1, PREG_SPLIT_NO_EMPTY);
            $html = collect($paragraphs ?: [])->map(
                fn (string $paragraph): string => '<p>'.nl2br(e($paragraph), false).'</p>',
            )->implode('');

            return $html === '' ? null : $this->sanitize($html);
        }

        if (is_array($content) && is_string($content['html'] ?? null)) {
            return $this->sanitize($content['html']);
        }

        return null;
    }

    public function editorContent(Berita $record): string
    {
        $content = $this->storedContent($record);
        $legacyImages = [];

        if (is_string($content)) {
            if (preg_match('/<\s*\/?\s*[a-z][^>]*>/i', $content) === 1) {
                $html = $content;
            } else {
                $paragraphs = preg_split('/(?:\r\n|\r|\n){2,}/', trim($content), -1, PREG_SPLIT_NO_EMPTY);
                $html = collect($paragraphs ?: [])->map(
                    fn (string $paragraph): string => '<p>'.nl2br(e($paragraph), false).'</p>',
                )->implode('');
            }
        } elseif (is_array($content) && is_string($content['html'] ?? null)) {
            $html = $content['html'];
            $legacyImages = is_array($content) && is_array($content['inline_images'] ?? null)
                ? $content['inline_images']
                : [];
        } elseif (is_array($content)) {
            $sections = is_array($content['sections'] ?? null)
                ? $content['sections']
                : (array_is_list($content) ? $content : []);
            $html = '';
            foreach ($sections as $section) {
                if (! is_array($section)) {
                    continue;
                }
                if (! empty($section['heading'])) {
                    $html .= '<h2>'.e($section['heading']).'</h2>';
                }
                foreach ($section['paragraphs'] ?? [] as $paragraph) {
                    $html .= '<p>'.e($paragraph).'</p>';
                }
                if (isset($section['image'])) {
                    $html .= $this->legacyImageHtml($section['image']);
                }
            }

            $legacyImages = is_array($content['inline_images'] ?? null)
                ? $content['inline_images']
                : [];
        } else {
            return '';
        }

        $html = $this->appendMissingLegacyImages($html, $legacyImages);

        return $this->sanitize($html);
    }

    public function save(array $input, ?Berita $record = null): Berita
    {
        abort_unless(auth()->user()?->role === 'admin', 403);
        $providedSlug = trim((string) ($input['slug'] ?? ''));
        if ($record === null && $providedSlug === '') {
            $input['slug'] = $this->uniqueSlug((string) ($input['judul'] ?? ''));
        } else {
            $input['slug'] = Str::slug($providedSlug !== '' ? $providedSlug : ($record?->slug ?? $input['judul'] ?? ''));
        }
        $data = Validator::make($input, [
            'judul' => ['required', 'string', 'max:255'], 'slug' => ['required', 'string', 'max:255', Rule::unique('beritas', 'slug')->ignore($record?->id)],
            'ringkasan' => ['required', 'string', 'max:5000'], 'isi' => ['required', 'string', 'max:200000'],
            'foto' => ['nullable', 'string', 'max:2048'], 'is_published' => ['required', 'boolean'], 'published_at' => ['nullable', 'date', 'required_if:is_published,1'],
        ])->validate();
        $data['isi'] = ['html' => $this->sanitize($data['isi'])];
        if ($record !== null && ($data['foto'] ?? null) === null) {
            unset($data['foto']);
        }
        $data['published_at'] = $data['is_published'] ? ($data['published_at'] ?? now()) : null;
        unset($data['is_published']);
        if ($record === null) {
            return Berita::create($data);
        }
        $record->update($data);

        return $record->refresh();
    }

    /**
     * @param  array<int, mixed>  $images
     */
    private function appendMissingLegacyImages(string $html, array $images): string
    {
        $existingSources = $this->imageSourceKeys($html);

        foreach ($images as $image) {
            $imageHtml = $this->legacyImageHtml($image);

            if ($imageHtml === '') {
                continue;
            }

            preg_match('/<img\s+src="([^"]+)"/i', $imageHtml, $matches);
            $sourceKey = isset($matches[1]) ? $this->imageSourceKey($matches[1]) : null;

            if ($sourceKey === null || in_array($sourceKey, $existingSources, true)) {
                continue;
            }

            $html .= $imageHtml;
            $existingSources[] = $sourceKey;
        }

        return $html;
    }

    private function legacyImageHtml(mixed $image): string
    {
        $source = is_array($image) ? ($image['src'] ?? null) : $image;

        if (! is_string($source) || $source === '' || preg_match('/^(?:[a-z]+:|[\\\\\/])/i', $source) === 1 || str_contains($source, '..')) {
            return '';
        }

        $publicRoot = realpath(public_path());
        $resolved = realpath(public_path($source));
        if ($resolved === false
            || $publicRoot === false
            || ! str_starts_with($resolved, $publicRoot.DIRECTORY_SEPARATOR)
            || ! is_file($resolved)
            || ! in_array(strtolower(pathinfo($resolved, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp', 'avif', 'gif'], true)
            || @getimagesize($resolved) === false) {
            return '';
        }

        $alt = is_array($image) && is_string($image['alt'] ?? null) ? $image['alt'] : '';

        return '<img src="'.e(asset($source)).'" alt="'.e($alt).'">';
    }

    /**
     * @return array<int, string>
     */
    private function imageSourceKeys(string $html): array
    {
        preg_match_all('/<img\b[^>]*\bsrc\s*=\s*(["\'])(.*?)\1/i', $html, $matches);

        return collect($matches[2] ?? [])
            ->map(fn (string $source): string => $this->imageSourceKey($source))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function imageSourceKey(string $source): ?string
    {
        $source = html_entity_decode(trim($source), ENT_QUOTES | ENT_HTML5);
        $parts = parse_url($source);

        if (! is_array($parts)) {
            return null;
        }

        $path = $parts['path'] ?? null;

        if (! is_string($path) || $path === '') {
            return null;
        }

        $path = rawurldecode(ltrim($path, '/'));
        $host = strtolower($parts['host'] ?? '');
        $applicationHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        if ($host !== '' && $host !== $applicationHost) {
            return $host.':'.($parts['port'] ?? '').'/'.$path.'?'.($parts['query'] ?? '');
        }

        return $path;
    }
}
