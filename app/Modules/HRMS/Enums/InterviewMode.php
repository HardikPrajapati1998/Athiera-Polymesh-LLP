<?php

namespace App\Modules\HRMS\Enums;

enum InterviewMode: string
{
    case InPerson = 'in_person';
    case Video = 'video';
    case Phone = 'phone';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
