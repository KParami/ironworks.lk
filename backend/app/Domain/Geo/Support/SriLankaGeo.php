<?php

namespace App\Domain\Geo\Support;

/**
 * Sri Lanka's 9 provinces and 25 districts (GEO-01, OD-05 2026-12-07).
 * Stable IDs = ISO 3166-2:LK codes. Names are public facts; no boundary dataset is used, so no
 * licence applies (recorded in docs/planning/03 / ADD-24). Sinhala/Tamil names await native review (TR5-01).
 */
final class SriLankaGeo
{
    /** @var array<string, array{en: string, si: string, ta: string}> */
    public const PROVINCES = [
        'LK-1' => ['en' => 'Western', 'si' => 'බස්නාහිර', 'ta' => 'மேல்'],
        'LK-2' => ['en' => 'Central', 'si' => 'මධ්‍යම', 'ta' => 'மத்திய'],
        'LK-3' => ['en' => 'Southern', 'si' => 'දකුණු', 'ta' => 'தென்'],
        'LK-4' => ['en' => 'Northern', 'si' => 'උතුරු', 'ta' => 'வட'],
        'LK-5' => ['en' => 'Eastern', 'si' => 'නැගෙනහිර', 'ta' => 'கிழக்கு'],
        'LK-6' => ['en' => 'North Western', 'si' => 'වයඹ', 'ta' => 'வடமேல்'],
        'LK-7' => ['en' => 'North Central', 'si' => 'උතුරු මැද', 'ta' => 'வடமத்திய'],
        'LK-8' => ['en' => 'Uva', 'si' => 'ඌව', 'ta' => 'ஊவா'],
        'LK-9' => ['en' => 'Sabaragamuwa', 'si' => 'සබරගමුව', 'ta' => 'சப்ரகமுவ'],
    ];

    /** @var array<string, array{province: string, en: string, si: string, ta: string}> */
    public const DISTRICTS = [
        'LK-11' => ['province' => 'LK-1', 'en' => 'Colombo', 'si' => 'කොළඹ', 'ta' => 'கொழும்பு'],
        'LK-12' => ['province' => 'LK-1', 'en' => 'Gampaha', 'si' => 'ගම්පහ', 'ta' => 'கம்பஹா'],
        'LK-13' => ['province' => 'LK-1', 'en' => 'Kalutara', 'si' => 'කළුතර', 'ta' => 'களுத்துறை'],
        'LK-21' => ['province' => 'LK-2', 'en' => 'Kandy', 'si' => 'මහනුවර', 'ta' => 'கண்டி'],
        'LK-22' => ['province' => 'LK-2', 'en' => 'Matale', 'si' => 'මාතලේ', 'ta' => 'மாத்தளை'],
        'LK-23' => ['province' => 'LK-2', 'en' => 'Nuwara Eliya', 'si' => 'නුවරඑළිය', 'ta' => 'நுவரெலியா'],
        'LK-31' => ['province' => 'LK-3', 'en' => 'Galle', 'si' => 'ගාල්ල', 'ta' => 'காலி'],
        'LK-32' => ['province' => 'LK-3', 'en' => 'Matara', 'si' => 'මාතර', 'ta' => 'மாத்தறை'],
        'LK-33' => ['province' => 'LK-3', 'en' => 'Hambantota', 'si' => 'හම්බන්තොට', 'ta' => 'அம்பாந்தோட்டை'],
        'LK-41' => ['province' => 'LK-4', 'en' => 'Jaffna', 'si' => 'යාපනය', 'ta' => 'யாழ்ப்பாணம்'],
        'LK-42' => ['province' => 'LK-4', 'en' => 'Kilinochchi', 'si' => 'කිලිනොච්චිය', 'ta' => 'கிளிநொச்சி'],
        'LK-43' => ['province' => 'LK-4', 'en' => 'Mannar', 'si' => 'මන්නාරම', 'ta' => 'மன்னார்'],
        'LK-44' => ['province' => 'LK-4', 'en' => 'Vavuniya', 'si' => 'වවුනියාව', 'ta' => 'வவுனியா'],
        'LK-45' => ['province' => 'LK-4', 'en' => 'Mullaitivu', 'si' => 'මුලතිව්', 'ta' => 'முல்லைத்தீவு'],
        'LK-51' => ['province' => 'LK-5', 'en' => 'Batticaloa', 'si' => 'මඩකලපුව', 'ta' => 'மட்டக்களப்பு'],
        'LK-52' => ['province' => 'LK-5', 'en' => 'Ampara', 'si' => 'අම්පාර', 'ta' => 'அம்பாறை'],
        'LK-53' => ['province' => 'LK-5', 'en' => 'Trincomalee', 'si' => 'ත්‍රිකුණාමලය', 'ta' => 'திருகோணமலை'],
        'LK-61' => ['province' => 'LK-6', 'en' => 'Kurunegala', 'si' => 'කුරුණෑගල', 'ta' => 'குருநாகல்'],
        'LK-62' => ['province' => 'LK-6', 'en' => 'Puttalam', 'si' => 'පුත්තලම', 'ta' => 'புத்தளம்'],
        'LK-71' => ['province' => 'LK-7', 'en' => 'Anuradhapura', 'si' => 'අනුරාධපුරය', 'ta' => 'அனுராதபுரம்'],
        'LK-72' => ['province' => 'LK-7', 'en' => 'Polonnaruwa', 'si' => 'පොළොන්නරුව', 'ta' => 'பொலன்னறுவை'],
        'LK-81' => ['province' => 'LK-8', 'en' => 'Badulla', 'si' => 'බදුල්ල', 'ta' => 'பதுளை'],
        'LK-82' => ['province' => 'LK-8', 'en' => 'Monaragala', 'si' => 'මොණරාගල', 'ta' => 'மொனராகலை'],
        'LK-91' => ['province' => 'LK-9', 'en' => 'Ratnapura', 'si' => 'රත්නපුර', 'ta' => 'இரத்தினபுரி'],
        'LK-92' => ['province' => 'LK-9', 'en' => 'Kegalle', 'si' => 'කෑගල්ල', 'ta' => 'கேகாலை'],
    ];

    /** Pilot direction (OD-05, proposed 2026-12-07): Colombo, Gampaha, Kalutara. Changed via admin settings. */
    public const PILOT = ['LK-11', 'LK-12', 'LK-13'];
}
