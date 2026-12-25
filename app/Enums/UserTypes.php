<?php

namespace App\Enums;

enum UserTypes: string
{
    case simple_user = 'simple_user';
    case group_admin = 'group_admin';
}
