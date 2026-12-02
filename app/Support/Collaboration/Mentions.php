<?php

namespace App\Support\Collaboration;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * Finds @mentions in a comment.
 *
 * "@" followed by a member's full name, or by the part of their email address
 * before the "@", mentions that member. Only members of the one organization
 * are ever matched; the longest match wins; anything else stays plain text.
 * If two members share a name, both are mentioned.
 */
final class Mentions
{
    /** @var array<string, list<User>> lower-case handle => the members it names */
    private array $handles = [];

    private ?string $pattern = null;

    /** @param  iterable<User>  $members */
    public function __construct(iterable $members)
    {
        foreach ($members as $member) {
            $name = preg_replace('/\s+/u', ' ', trim((string) $member->name));

            foreach (array_unique([mb_strtolower($name), mb_strtolower(strstr((string) $member->email, '@', true) ?: '')]) as $handle) {
                if ($handle !== '') {
                    $this->handles[$handle][] = $member;
                }
            }
        }

        if ($this->handles !== []) {
            $handles = array_map(strval(...), array_keys($this->handles));

            // Longest first: the alternation takes the first handle that fits.
            usort($handles, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

            // A mention starts a word (so the "@" inside an email address is not
            // one) and ends at the end of a word.
            $this->pattern = '/(?<![\pL\pN_.@])@('.implode('|', array_map(fn (string $handle) => preg_quote($handle, '/'), $handles)).')(?![\pL\pN_])/iu';
        }
    }

    public static function for(Organization $organization): self
    {
        return new self($organization->users()->orderBy('users.id')->get(['users.id', 'users.name', 'users.email']));
    }

    /**
     * The members a text mentions, each once.
     *
     * @return Collection<int, User>
     */
    public function users(string $text): Collection
    {
        $users = [];

        foreach ($this->split($text) as [, $mentioned]) {
            foreach ($mentioned as $user) {
                $users[$user->getKey()] = $user;
            }
        }

        return collect(array_values($users));
    }

    /**
     * The text as safe HTML: everything escaped, line breaks kept, mentions
     * highlighted.
     */
    public function html(string $text): HtmlString
    {
        $html = '';

        foreach ($this->split($text) as [$part, $mentioned]) {
            $html .= $mentioned === []
                ? e($part)
                : '<span class="mention font-semibold text-accent">'.e($part).'</span>';
        }

        return new HtmlString(nl2br($html, false));
    }

    /**
     * The text cut into pieces: plain text (no users) and mentions (their users).
     *
     * @return list<array{string, list<User>}>
     */
    private function split(string $text): array
    {
        if ($this->pattern === null || ! preg_match_all($this->pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
            return [[$text, []]];
        }

        $parts = [];
        $position = 0;

        foreach ($matches[0] as $index => [$mention, $offset]) {
            if ($offset > $position) {
                $parts[] = [substr($text, $position, $offset - $position), []];
            }

            $parts[] = [$mention, $this->handles[mb_strtolower($matches[1][$index][0])] ?? []];
            $position = $offset + strlen($mention);
        }

        if ($position < strlen($text)) {
            $parts[] = [substr($text, $position), []];
        }

        return $parts;
    }
}
