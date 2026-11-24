<?php

declare(strict_types=1);

namespace Vizyon\Feature\Preview\Service;

use DateTimeImmutable;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Blog\Model\{BlogInput, PostFields, PostSlug};
use Vizyon\Feature\Blog\Service\{BlogService, RichTextRenderer};
use Vizyon\Feature\Content\Model\SectionInput;
use Vizyon\Feature\Preview\Model\{PreviewDocument, PreviewTarget, PreviewUploads};
use Vizyon\Shared\Http\ApiException;

/** Previews an unsaved or new blog post on its own post URL, shaped like a published post. */
final class PostPreview implements PreviewBuilder
{
    /** Reuses the blog editor's scope, locale and permission checks. */
    public function __construct(private BlogService $blog) {}

    public function build(User $actor, PreviewTarget $target, mixed $payload, PreviewUploads $uploads): PreviewDocument
    {
        $data = $target->id === null ? $this->blog->overview($actor, (string) $target->key, $target->locale, 0)
            : $this->blog->detail($actor, (string) $target->key, $target->locale, $target->id);
        if (!$data['canEdit']) throw new ApiException(403, 'blog_forbidden', 'Nur Administratoren und Redakteure können Beiträge in der Vorschau ansehen.');
        $input = BlogInput::fromInput($payload, $data['schemaHash']);
        $definitions = $data['blog']['elements']; $post = $data['post'] ?? null;
        $media = PreviewMedia::of($post['media'] ?? [], $uploads);
        $values = (new SectionInput($media->accept(...)))->values($definitions, $input->elements, $post['elements'] ?? []);
        $title = PostFields::label($definitions, $values, $input->body);
        return new PreviewDocument($data['key'], $data['locale'], post: [
            'id' => $post['id'] ?? 'preview', 'title' => $title, 'body' => $input->body, 'bodyDelta' => $input->bodyDelta,
            'elements' => $values, 'slug' => $post['slug'] ?? PostSlug::fromTitle($title),
            'publishedAt' => $post['publishedAt'] ?? (new DateTimeImmutable())->format(DATE_ATOM),
            'bodyHtml' => RichTextRenderer::render($input->bodyDelta, $input->body),
            'media' => array_values($media->documents()), 'commentsEnabled' => false,
        ]);
    }
}
