<?php

namespace App\Enums;

enum LessonStatuses: string
{
    case published = 'published';
    case hide_from_users = 'hide_from_users';
    case hide_from_all = 'hide_from_all';
}
