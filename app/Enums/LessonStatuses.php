<?php

namespace App\Enums;

enum LessonStatuses
{
    case published;
    case hide_from_users;
    case hide_from_all;
}
