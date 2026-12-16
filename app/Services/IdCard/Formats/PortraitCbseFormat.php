<?php

namespace App\Services\IdCard\Formats;

use App\Services\IdCard\Contracts\IdCardFormatInterface;

class PortraitCbseFormat implements IdCardFormatInterface
{
    public function key(): string
    {
        return 'portrait_cbse';
    }

    public function name(): string
    {
        return 'Portrait CBSE School ID Card';
    }

    public function description(): string
    {
        return 'Standard CR80 Portrait (54 x 85.6 mm / 300 DPI: 638 x 1011 px) PVC & laminated school ID card.';
    }

    public function orientation(): string
    {
        return 'portrait';
    }

    public function dimensions(): array
    {
        return [
            'width_mm' => 54.0,
            'height_mm' => 85.6,
            'width_cm' => 5.4,
            'height_cm' => 8.56,
            'width_px_300dpi' => 638,
            'height_px_300dpi' => 1011,
            'corner_radius_mm' => 3.2,
            'photo_width_mm' => 25.0,
            'photo_height_mm' => 30.0,
            'a4_columns' => 3,
            'a4_rows' => 3,
            'a4_gap_x_mm' => 6.0,
            'a4_gap_y_mm' => 5.0,
        ];
    }

    public function defaultConfig(): array
    {
        return [
            'school_name' => 'LOKMANYA VIDYA NIKETAN',
            'school_address' => 'Lokmanya Nagar, Kesar Bagh Road, Indore - 452009',
            'affiliation_no' => 'CBSE Affiliation No. 1030429',
            'logo_path' => 'assets/backend/images/LVN-logo.png',
            'signature_path' => 'assets/backend/images/signature-removebg-preview.png',
            'accent_primary' => '#0b5d69',
            'accent_secondary' => '#1b2b6b',
            'show_session' => true,
            'show_father_name' => true,
            'show_mother_name' => false,
            'show_dob' => false,
            'show_blood_group' => false,
            'show_contact' => true,
            'show_address' => true,
            'show_signature' => true,
        ];
    }

    public function cardView(): string
    {
        return 'backend.id_cards.formats.portrait_cbse';
    }
}
