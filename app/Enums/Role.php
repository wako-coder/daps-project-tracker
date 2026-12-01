<?php

namespace App\Enums;

enum Role: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Member = 'member';
    case Viewer = 'viewer';

    public function label(): string
    {
        return __(ucfirst($this->value));
    }

    /** Members, projects, budgets and settings. */
    public function canManage(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    /** Everyone except viewers can change things (tasks, later comments and expenses). */
    public function canWrite(): bool
    {
        return $this !== self::Viewer;
    }

    /**
     * The roles an admin can hand out. Owner is not one of them: there is
     * exactly one owner, changed only by transferring ownership.
     *
     * @return list<self>
     */
    public static function assignable(): array
    {
        return [self::Admin, self::Member, self::Viewer];
    }
}
