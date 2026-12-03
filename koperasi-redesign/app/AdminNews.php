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
        $html = $this->publicHtml($content);

        if ($html !== null) {
            return $html;
        }

        if (! is_array($content)) {
            return '';
        }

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
        }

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
        if ($record !== null) {
            $storedContent = $this->storedContent($record);
            $legacySections = is_array($storedContent) && is_array($storedContent['sections'] ?? null)
                ? $storedContent['sections']
                : (is_array($storedContent) && array_is_list($storedContent) ? $storedContent : []);
            $images = is_array($storedContent) ? ($storedContent['inline_images'] ?? []) : [];
            if ($images === []) {
                $images = collect($legacySections)
                    ->filter(fn (mixed $section): bool => is_array($section) && isset($section['image']))
                    ->pluck('image')
                    ->values()
                    ->all();
            }
            if ($images !== []) {
                $data['isi']['inline_images'] = $images;
            }
        }
        $data['published_at'] = $data['is_published'] ? ($data['published_at'] ?? now()) : null;
        unset($data['is_published']);
        if ($record === null) {
            return Berita::create($data);
        }
        $record->update($data);

        return $record->refresh();
    }
}
