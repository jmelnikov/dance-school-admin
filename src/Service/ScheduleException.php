<?php

namespace App\Service;

/**
 * Расписание нельзя сохранить. Текст исключения показывается администратору.
 */
class ScheduleException extends \RuntimeException
{
}
