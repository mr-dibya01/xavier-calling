<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Carbon;

class Desk
{
    public static function id(): string
    {
        return 'c'.bin2hex(random_bytes(12));
    }

    public static function target(): int
    {
        return max(1, (int) Setting::value('admissionTarget', '210'));
    }

    public static function collegeName(): string
    {
        return trim(Setting::value('collegeName', 'Xavier Hotel Management')) ?: 'Xavier Hotel Management';
    }

    public static function collegeCity(): string
    {
        return trim(Setting::value('collegeCity', 'Bhubaneswar')) ?: 'Bhubaneswar';
    }

    public static function yearLabel(): string
    {
        $stored = trim(Setting::value('academicYear'));
        if ($stored !== '') {
            return $stored;
        }
        $year = (int) Carbon::now('Asia/Kolkata')->year;

        return $year.'-'.substr((string) ($year + 1), -2);
    }

    public static function callingWindow(): string
    {
        $start = max(0, min(23, (int) Setting::value('callingStart', '0')));
        $end = max(1, min(24, (int) Setting::value('callingEnd', '24')));
        if ($start === 0 && $end === 24) {
            return '24 hours IST';
        }

        return sprintf('%d:00–%d:00 IST', $start, $end);
    }

    public static function sourceLabel(?string $source): string
    {
        $key = strtolower(trim((string) $source));

        return match ($key) {
            'website' => 'Website',
            'qr' => 'QR',
            'referral' => 'Referral',
            'social_media_ads', 'social-media-ads', 'social_ads', 'meta_ads' => 'Social Media Ads',
            'phone_calls', 'phone-calls', 'phone', 'call', 'inbound_call' => 'Phone Calls',
            'facebook' => 'Facebook',
            'google' => 'Google',
            'instagram' => 'Instagram',
            'whatsapp' => 'WhatsApp',
            'shiksha' => 'Shiksha',
            'walk-in', 'walkin', 'manual' => 'Walk-in',
            'collegedunia' => 'CollegeDunia',
            'collegedekho' => 'CollegeDekho',
            '' => 'Other',
            default => ucwords(str_replace(['_', '-'], ' ', $key)),
        };
    }

    public static function ist(mixed $value): string
    {
        if (! $value) {
            return '—';
        }

        return Carbon::parse($value)->timezone('Asia/Kolkata')->format('d M Y, h:i A');
    }

    public static function clock(mixed $value): string
    {
        if (! $value) {
            return '—';
        }

        return Carbon::parse($value)->timezone('Asia/Kolkata')->format('h:i A');
    }

    public static function duration(?int $seconds): string
    {
        if (! $seconds || $seconds < 0) {
            return '0:00';
        }
        $minutes = intdiv($seconds, 60);
        $rest = $seconds % 60;

        return $minutes.':'.str_pad((string) $rest, 2, '0', STR_PAD_LEFT);
    }

    public static function delta(int $now, int $then): ?int
    {
        if ($then <= 0) {
            return $now > 0 ? 100 : null;
        }

        return (int) round((($now - $then) / $then) * 100);
    }

    public static function ago(mixed $value): string
    {
        if (! $value) {
            return '—';
        }

        return Carbon::parse($value)->timezone('Asia/Kolkata')->diffForHumans();
    }

    public static function dueLabel(mixed $value): string
    {
        if (! $value) {
            return '—';
        }
        $due = Carbon::parse($value)->timezone('Asia/Kolkata');
        if ($due->isPast()) {
            return 'Overdue · '.$due->format('d M, h:i A');
        }
        if ($due->isToday()) {
            return 'Today · '.$due->format('h:i A');
        }

        return $due->format('d M, h:i A');
    }

    public static function dialNote(?string $value): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return '—';
        }
        $status = 0;
        if (preg_match('/^Exotel(?: hangup| redirect)? (\d{3}):\s*(.*)$/s', $raw, $match)) {
            $status = (int) $match[1];
            $raw = trim((string) $match[2]) !== '' ? (string) $match[2] : $raw;
        }
        $message = $raw;
        if (preg_match('/<Message>([\s\S]*?)<\/Message>/i', $raw, $match)) {
            $message = html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
        } elseif (str_contains($raw, '{')) {
            $json = json_decode($raw, true);
            if (is_array($json)) {
                $nested = is_array($json['RestException'] ?? null) ? $json['RestException'] : $json;
                $message = (string) ($nested['Message'] ?? $nested['message'] ?? $nested['error'] ?? $json['Message'] ?? $json['message'] ?? $json['error'] ?? $message);
            }
        }
        $message = trim(preg_replace('/\s+/', ' ', strip_tags($message)) ?? '');
        $lower = strtolower($message.' '.$raw);
        if (str_contains($lower, 'kyc')) {
            return 'Exotel KYC is pending. Outbound calls are blocked until Exotel verifies the account.';
        }
        if ($status === 401 || str_contains($lower, 'authenticate') || str_contains($lower, 'unauthorized')) {
            return 'Exotel login failed. Check the API key and token.';
        }
        if ($message !== '' && ! str_contains($message, '<?xml') && ! str_contains(strtolower($message), '<twilio')) {
            return $status ? 'Exotel '.$status.': '.$message : $message;
        }
        if ($status === 403) {
            return 'Exotel refused the call (403).';
        }
        if ($status) {
            return 'Exotel '.$status.': call did not start.';
        }

        return $message !== '' ? $message : 'Call failed.';
    }

    public static function englishCity(?string $value): ?string
    {
        $raw = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
        if ($raw === '') {
            return null;
        }
        $cityMap = [
            'ଭୁବନେଶ୍ୱର' => 'Bhubaneswar', 'ଭୁବନେଶ୍ବର' => 'Bhubaneswar', 'ଭୁବନେସର' => 'Bhubaneswar', 'ଭୁବନେଶ୍ୱରରୁ' => 'Bhubaneswar',
            'भुवनेश्वर' => 'Bhubaneswar', 'bhubaneswar' => 'Bhubaneswar', 'bhubenswer' => 'Bhubaneswar', 'bhubneswar' => 'Bhubaneswar', 'bbsr' => 'Bhubaneswar',
            'କଟକ' => 'Cuttack', 'कटक' => 'Cuttack', 'cuttack' => 'Cuttack',
            'ପୁରୀ' => 'Puri', 'पुरी' => 'Puri', 'puri' => 'Puri',
            'ରାଉରକେଲା' => 'Rourkela', 'राउरकेला' => 'Rourkela', 'rourkela' => 'Rourkela',
            'ସମ୍ବଲପୁର' => 'Sambalpur', 'संबलपुर' => 'Sambalpur', 'sambalpur' => 'Sambalpur',
            'ବ୍ରହ୍ମପୁର' => 'Berhampur', 'बरहामपुर' => 'Berhampur', 'berhampur' => 'Berhampur', 'brahmapur' => 'Berhampur',
            'ବାଲେଶ୍ୱର' => 'Balasore', 'ବାଲେଶ୍ବର' => 'Balasore', 'बालासोर' => 'Balasore', 'balasore' => 'Balasore', 'baleswar' => 'Balasore',
            'ଭଦ୍ରକ' => 'Bhadrak', 'भद्रक' => 'Bhadrak', 'bhadrak' => 'Bhadrak',
            'ଯାଜପୁର' => 'Jajpur', 'जाजपुर' => 'Jajpur', 'jajpur' => 'Jajpur',
            'ଖୋର୍ଦ୍ଧା' => 'Khordha', 'ଖୋର୍ଧା' => 'Khordha', 'खोर्धा' => 'Khordha', 'khordha' => 'Khordha', 'khurda' => 'Khordha',
            'ଅନୁଗୁଳ' => 'Angul', 'ଅନଗୁଳ' => 'Angul', 'अंगुल' => 'Angul', 'angul' => 'Angul',
            'କେନ୍ଦ୍ରାପଡ଼ା' => 'Kendrapara', 'କେନ୍ଦ୍ରାପଡା' => 'Kendrapara', 'केंद्रपाड़ा' => 'Kendrapara',
            'ଜଗତସିଂହପୁର' => 'Jagatsinghpur', 'ଢେଙ୍କାନାଳ' => 'Dhenkanal', 'କୋରାପୁଟ' => 'Koraput',
            'ରାୟଗଡ଼ା' => 'Rayagada', 'ରାୟଗଡା' => 'Rayagada', 'ବାରିପଦା' => 'Baripada', 'ମୟୂରଭଞ୍ଜ' => 'Mayurbhanj',
            'ଝାରସୁଗୁଡ଼ା' => 'Jharsuguda', 'ଝାରସୁଗୁଡା' => 'Jharsuguda', 'ପାରାଦ୍ୱୀପ' => 'Paradip', 'ପାରାଦ୍ଵୀପ' => 'Paradip',
            'ପାରାଦୀପ' => 'Paradip', 'କେନ୍ଦୁଝର' => 'Keonjhar', 'ବଲାଙ୍ଗୀର' => 'Balangir', 'ବଲାଙ୍ଗିର' => 'Balangir',
            'ବରଗଡ଼' => 'Bargarh', 'ବରଗଡ' => 'Bargarh', 'ନୟାଗଡ଼' => 'Nayagarh', 'ନୟାଗଡ' => 'Nayagarh',
            'ଗଞ୍ଜାମ' => 'Ganjam', 'କଳାହାଣ୍ଡି' => 'Kalahandi',
            'କଲିକତା' => 'Kolkata', 'କୋଲକାତା' => 'Kolkata', 'कोलकाता' => 'Kolkata',
            'ଦିଲ୍ଲୀ' => 'Delhi', 'ନୂଆଦିଲ୍ଲୀ' => 'Delhi', 'दिल्ली' => 'Delhi',
            'ବେଙ୍ଗାଲୁରୁ' => 'Bengaluru', 'बैंगलोर' => 'Bengaluru',
            'ହାଇଦ୍ରାବାଦ' => 'Hyderabad', 'हैदराबाद' => 'Hyderabad',
            'ମୁମ୍ବାଇ' => 'Mumbai', 'मुंबई' => 'Mumbai',
            'ରାଞ୍ଚି' => 'Ranchi', 'रांची' => 'Ranchi',
            'ରାୟପୁର' => 'Raipur', 'रायपुर' => 'Raipur',
            'ପାଟନା' => 'Patna', 'पटना' => 'Patna',
            'ବିଶାଖାପାଟଣା' => 'Visakhapatnam', 'ଚେନ୍ନାଇ' => 'Chennai', 'चेन्नई' => 'Chennai',
        ];
        $lower = mb_strtolower($raw, 'UTF-8');
        foreach ($cityMap as $needle => $english) {
            if (mb_strpos($lower, mb_strtolower($needle, 'UTF-8')) !== false) {
                return $english;
            }
        }
        $stripped = preg_replace(
            '/(?:\b(?:i am|im|speaking|calling|from|live in|living in|staying in|main|hum|mein)\b|ମୁଁ|ମୋ ଘର|ମୋର|ଆମେ|ରୁ କହୁଛି|ରୁ କହୁଅଛି|କହୁଛି|କହୁଅଛି|ଅଟେ|ରୁ|मैं|मेरा घर|हम|से बोल रहा हूँ|से बोल रही हूँ|से बोल रहा हूं|से|में|[।.!?,])+/iu',
            ' ',
            $raw
        ) ?? $raw;
        $cleaned = trim(preg_replace('/\s+/u', ' ', $stripped) ?? '');
        if ($cleaned === '') {
            $cleaned = $raw;
        }
        if (preg_match('/[\x{0900}-\x{097F}\x{0B00}-\x{0B7F}]/u', $cleaned)) {
            $roman = self::englishName($cleaned);

            return $roman !== '' ? $roman : null;
        }

        return ucwords(strtolower($cleaned));
    }

    public static function englishBestTime(?string $value): ?string
    {
        $raw = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
        if ($raw === '') {
            return null;
        }
        if (! preg_match('/[\x{0900}-\x{097F}\x{0B00}-\x{0B7F}]/u', $raw)) {
            return $raw;
        }
        $patterns = [
            '/ଆପଣ କୁହନ୍ତୁ|ଯେତେବେଳେ|ଯେକୌଣସି|ଅସୁବିଧା ନାହିଁ|कभी भी|आप बताइए|आप कहें/u' => 'Anytime',
            '/ସକାଳ|ସକାଳେ|सुबह/u' => 'Morning',
            '/ଦିନବେଳା|ଦିନ|ଅପରାହ୍ନ|दोपहर/u' => 'Afternoon',
            '/ସନ୍ଧ୍ୟାରେ|ସନ୍ଧ୍ୟା|ଶାମ|शाम/u' => 'Evening',
            '/ରାତିରେ|ରାତି|रात/u' => 'Night',
            '/ଆସନ୍ତାକାଲି|କାଲି|कल/u' => 'Tomorrow',
            '/ଆଜି|आज/u' => 'Today',
        ];
        foreach ($patterns as $regex => $english) {
            if (preg_match($regex, $raw)) {
                return $english;
            }
        }
        $roman = self::englishName(rtrim($raw, '।. '));

        return $roman !== '' ? $roman : 'Anytime';
    }

    public static function englishName(?string $value): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
        if ($text === '' || ! preg_match('/[\x{0900}-\x{097F}\x{0B00}-\x{0B7F}]/u', $text)) {
            return $text;
        }

        return collect(explode(' ', $text))
            ->map(fn (string $word) => self::titleEnglish(self::transliterateIndicWord($word)))
            ->filter()
            ->implode(' ');
    }

    private static function titleEnglish(string $word): string
    {
        if ($word === '') {
            return $word;
        }

        return mb_strtoupper(mb_substr($word, 0, 1)).mb_strtolower(mb_substr($word, 1));
    }

    private static function transliterateIndicWord(string $word): string
    {
        $ind = [
            'ଅ' => 'a', 'ଆ' => 'a', 'ଇ' => 'i', 'ଈ' => 'i', 'ଉ' => 'u', 'ଊ' => 'u', 'ଋ' => 'ri', 'ଏ' => 'e', 'ଐ' => 'ai', 'ଓ' => 'o', 'ଔ' => 'au',
            'अ' => 'a', 'आ' => 'a', 'इ' => 'i', 'ई' => 'i', 'उ' => 'u', 'ऊ' => 'u', 'ऋ' => 'ri', 'ए' => 'e', 'ऐ' => 'ai', 'ओ' => 'o', 'औ' => 'au',
        ];
        $cons = [
            'କ' => 'k', 'ଖ' => 'kh', 'ଗ' => 'g', 'ଘ' => 'gh', 'ଙ' => 'ng', 'ଚ' => 'ch', 'ଛ' => 'chh', 'ଜ' => 'j', 'ଝ' => 'jh', 'ଞ' => 'ny',
            'ଟ' => 't', 'ଠ' => 'th', 'ଡ' => 'd', 'ଢ' => 'dh', 'ଣ' => 'n', 'ତ' => 't', 'ଥ' => 'th', 'ଦ' => 'd', 'ଧ' => 'dh', 'ନ' => 'n',
            'ପ' => 'p', 'ଫ' => 'ph', 'ବ' => 'b', 'ଭ' => 'bh', 'ମ' => 'm', 'ଯ' => 'y', 'ୟ' => 'y', 'ର' => 'r', 'ଲ' => 'l', 'ଳ' => 'l', 'ୱ' => 'w',
            'ଶ' => 'sh', 'ଷ' => 'sh', 'ସ' => 's', 'ହ' => 'h',
            'क' => 'k', 'ख' => 'kh', 'ग' => 'g', 'घ' => 'gh', 'ङ' => 'ng', 'च' => 'ch', 'छ' => 'chh', 'ज' => 'j', 'झ' => 'jh', 'ञ' => 'ny',
            'ट' => 't', 'ठ' => 'th', 'ड' => 'd', 'ढ' => 'dh', 'ण' => 'n', 'त' => 't', 'थ' => 'th', 'द' => 'd', 'ध' => 'dh', 'न' => 'n',
            'प' => 'p', 'फ' => 'ph', 'ब' => 'b', 'भ' => 'bh', 'म' => 'm', 'य' => 'y', 'र' => 'r', 'ल' => 'l', 'व' => 'v',
            'श' => 'sh', 'ष' => 'sh', 'स' => 's', 'ह' => 'h',
        ];
        $matra = [
            'ା' => 'a', 'ି' => 'i', 'ୀ' => 'i', 'ୁ' => 'u', 'ୂ' => 'u', 'ୃ' => 'ri', 'େ' => 'e', 'ୈ' => 'ai', 'ୋ' => 'o', 'ୌ' => 'au',
            'ा' => 'a', 'ि' => 'i', 'ी' => 'i', 'ु' => 'u', 'ू' => 'u', 'ृ' => 'ri', 'े' => 'e', 'ै' => 'ai', 'ो' => 'o', 'ौ' => 'au',
        ];
        $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = '';
        $len = count($chars);
        for ($i = 0; $i < $len; $i++) {
            $ch = $chars[$i];
            if (in_array($ch, ["\u{200C}", "\u{200D}", '଼', '़'], true)) {
                continue;
            }
            if (isset($ind[$ch])) {
                $out .= $ind[$ch];
                continue;
            }
            if (isset($cons[$ch])) {
                $next = $chars[$i + 1] ?? null;
                if ($next && isset($matra[$next])) {
                    $out .= $cons[$ch].$matra[$next];
                    $i++;
                    continue;
                }
                if ($next === '୍' || $next === '्') {
                    $out .= $cons[$ch];
                    $i++;
                    continue;
                }
                $atEnd = $i === $len - 1;
                $out .= $cons[$ch].($atEnd && $cons[$ch] !== 'y' ? '' : 'a');
                continue;
            }
            if (in_array($ch, ['ଂ', 'ଁ', 'ं', 'ँ'], true)) {
                $out .= 'n';
                continue;
            }
            if ($ch === 'ଃ' || $ch === 'ः') {
                $out .= 'h';
                continue;
            }
            if (isset($matra[$ch]) || $ch === '୍' || $ch === '्') {
                continue;
            }
            $out .= $ch;
        }

        return $out;
    }
}
