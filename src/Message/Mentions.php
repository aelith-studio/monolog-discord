<?php

declare(strict_types=1);

namespace Aelith\MonologDiscord\Message;

/**
 * The roles and users a message pings. Nothing else can ping: a logged "@everyone" stays text.
 */
final class Mentions
{
    /** @var list<string> */
    public readonly array $roles;
    /** @var list<string> */
    public readonly array $users;

    /**
     * @param list<string|int> $roles Discord role IDs
     * @param list<string|int> $users Discord user IDs
     */
    public function __construct(array $roles = [], array $users = [])
    {
        $this->roles = self::ids($roles, 'role');
        $this->users = self::ids($users, 'user');
    }

    public function isEmpty(): bool
    {
        return [] === $this->roles && [] === $this->users;
    }

    /**
     * The message text that pings them.
     */
    public function toContent(): string
    {
        return implode(' ', [
            ...array_map(static fn (string $id): string => '<@&'.$id.'>', $this->roles),
            ...array_map(static fn (string $id): string => '<@'.$id.'>', $this->users),
        ]);
    }

    /**
     * Discord's allowed_mentions: only these roles and users, never @everyone, @here or a mention from the text.
     *
     * @return array{parse: list<string>, roles: list<string>, users: list<string>}
     */
    public function toAllowedMentions(): array
    {
        return ['parse' => [], 'roles' => $this->roles, 'users' => $this->users];
    }

    /**
     * Two Mentions with the same key ping the same people.
     */
    public function key(): string
    {
        return implode(',', $this->roles).'|'.implode(',', $this->users);
    }

    /**
     * @param list<string|int> $ids
     *
     * @return list<string>
     */
    private static function ids(array $ids, string $kind): array
    {
        $ids = array_values(array_unique(array_map('strval', $ids)));
        foreach ($ids as $id) {
            if (1 !== preg_match('/^\d{1,20}$/', $id)) {
                throw new \InvalidArgumentException(\sprintf('"%s" is not a Discord %s ID: it should be digits only.', $id, $kind));
            }
        }
        if (\count($ids) > Limits::MENTIONS_PER_KIND) {
            throw new \InvalidArgumentException(\sprintf('Discord pings at most %d %ss per message, %d given.', Limits::MENTIONS_PER_KIND, $kind, \count($ids)));
        }

        return $ids;
    }
}
