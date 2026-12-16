<?php

declare(strict_types=1);

/**
 * This file is part of Koru.
 *
 * (c) Lonnie Ezell <lonnieje@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Koru;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\I18n\Time;

/**
 * The form for a new topic or a reply: what it holds, and what is wrong with it. The `post_form` view shows it. Making one
 * starts a session, so only do that for a member.
 */
class PostForm
{
    public const int MAX_TITLE = 255;

    /**
     * Characters in a post. Rendering the worst of this length takes a second or two.
     */
    public const int MAX_BODY = 50000;

    /**
     * A field that people don't see and bots fill in.
     */
    public const string TRAP = 'website';

    /**
     * Nobody fills in the form faster than this.
     */
    private const int MIN_SECONDS = 3;

    private const string SESSION_KEY = 'koru_form_key';

    public string $title = '';
    public string $body  = '';

    /**
     * When the form was first shown, signed so that a bot can't make one up.
     */
    public string $started;

    /**
     * What is wrong, by field. `form` is about the whole of it.
     *
     * @var array{title?: string, body?: string, form?: string}
     */
    public array $errors = [];

    /**
     * @param string              $action   the address the form posts to
     * @param PostingRefusal|null $refusal  why the member may not post, whatever they write; from Posting::refusal()
     * @param bool                $hasTitle whether it's for a topic, not a reply
     */
    public function __construct(public readonly string $action, public ?PostingRefusal $refusal, public readonly bool $hasTitle = false)
    {
        $this->started = self::sign(Time::now()->getTimestamp());
    }

    /**
     * Takes over what was sent, and checks it.
     */
    public function fill(IncomingRequest $request): void
    {
        $this->title = trim((string) preg_replace('/\s+/u', ' ', self::text($request, 'title')));
        // Browsers send Windows line endings.
        $this->body = str_replace(["\r\n", "\r"], "\n", self::text($request, 'body'));

        $started = self::text($request, 'started');
        // Not a cast of the whole, which would read a signature that starts like `7e12` as an exponent.
        $shownAt = (int) explode('.', $started)[0];
        $isKnown = hash_equals(self::sign($shownAt), $started);

        if ($isKnown) {
            // The next try doesn't have to wait again.
            $this->started = $started;
        }

        $this->errors = array_filter([
            'title' => $this->hasTitle ? self::problemWith($this->title, self::MAX_TITLE, 'Koru.titleRequired') : null,
            'body'  => self::problemWith($this->body, self::MAX_BODY, 'Koru.bodyRequired'),
            'form'  => match (true) {
                self::text($request, self::TRAP) !== ''                                  => (string) lang('Koru.trapFilled'),
                ! $isKnown || Time::now()->getTimestamp() - $shownAt < self::MIN_SECONDS => (string) lang('Koru.tooQuick'),
                default                                                                  => null,
            },
        ]);
    }

    public function canBeSaved(): bool
    {
        return $this->errors === [] && $this->refusal === null;
    }

    /**
     * Whether there is something in the form to lose.
     */
    public function isEmpty(): bool
    {
        return $this->title === '' && $this->body === '';
    }

    private static function problemWith(string $text, int $max, string $whenEmpty): ?string
    {
        return match (true) {
            // Only spaces, line breaks and characters that don't show, such as a zero-width space.
            preg_match('/[^\p{Cc}\p{Cf}\p{Z}]/u', $text) !== 1 => (string) lang($whenEmpty),
            mb_strlen($text) > $max                            => (string) lang('Koru.tooLong', [$max]),
            default                                            => null,
        };
    }

    /**
     * The time with a signature that only this session can make.
     */
    private static function sign(int $time): string
    {
        $key = session(self::SESSION_KEY);

        if (! is_string($key)) {
            $key = bin2hex(random_bytes(16));
            session()->set(self::SESSION_KEY, $key);
        }

        return $time . '.' . hash_hmac('sha256', (string) $time, $key);
    }

    /**
     * A field as text, whatever was sent. Some databases refuse NUL, and broken UTF-8 fails in many places.
     */
    private static function text(IncomingRequest $request, string $field): string
    {
        $value = $request->getPost($field);

        return is_string($value) ? str_replace("\0", '', mb_scrub($value, 'UTF-8')) : '';
    }
}
