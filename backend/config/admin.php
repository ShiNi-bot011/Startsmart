<?php
// Put your own secret code between the quotes on the define() line below.
// Leave it as '' (empty) to switch admin registration off.

define('ADMIN_INVITE_CODE', getenv('ADMIN_INVITE_CODE') ?: 'AdminInviteCode');

function adminRegistrationEnabled(): bool
{
    return ADMIN_INVITE_CODE !== '';
}