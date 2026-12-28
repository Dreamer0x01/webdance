<?php

namespace App\Support;

/**
 * Приведение телефона к виду, в котором он лежит в базе: +7 и десять цифр.
 *
 * Колонка phone уникальна, поэтому «+7 (901) 000-00-01» и «89010000001» обязаны
 * превращаться в одну и ту же строку — иначе один человек заведёт два аккаунта.
 */
class Phone
{
    /**
     * Нормализовать номер. Непохожая на телефон строка возвращается как есть,
     * чтобы о её формате сообщила валидация, а не этот метод.
     */
    public static function normalize(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (strlen($digits) === 11 && ($digits[0] === '8' || $digits[0] === '7'))
        {
            return '+7'.substr($digits, 1);
        }

        if (strlen($digits) === 10)
        {
            return '+7'.$digits;
        }

        return trim((string) $phone);
    }
}
