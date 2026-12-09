<?php

namespace App\Modules\HRMS\Enums;

enum CandidateStatus: string
{
    case Applied = 'applied';
    case Shortlisted = 'shortlisted';
    case InterviewScheduled = 'interview_scheduled';
    case Interviewed = 'interviewed';
    case Selected = 'selected';
    case Offered = 'offered';
    case Hired = 'hired';
    case Rejected = 'rejected';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
