<?php

namespace App\Twig;

use App\Service\PhoneNumber;
use Twig\Attribute\AsTwigFilter;

class AppExtension
{
    private const DAYS = [1 => 'пн', 'вт', 'ср', 'чт', 'пт', 'сб', 'вс'];
    private const MONTHS = [
        1 => 'января', 'февраля', 'марта', 'апреля', 'мая', 'июня',
        'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря',
    ];

    #[AsTwigFilter('ru_date')]
    public function date(\DateTimeInterface $date): string
    {
        return sprintf('%s, %d %s', self::DAYS[(int) $date->format('N')], $date->format('j'), self::MONTHS[(int) $date->format('n')]);
    }

    #[AsTwigFilter('phone')]
    public function phone(string $phone): string
    {
        return PhoneNumber::format($phone);
    }
}
