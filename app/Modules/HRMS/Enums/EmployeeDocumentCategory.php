<?php

namespace App\Modules\HRMS\Enums;

enum EmployeeDocumentCategory: string
{
    case Resume = 'resume';
    case IdentityProof = 'identity-proof';
    case AddressProof = 'address-proof';
    case EducationCertificate = 'education-certificate';
    case ExperienceCertificate = 'experience-certificate';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
