<?php

namespace App\Services;

use App\Models\Call;
use Illuminate\Support\Facades\Http;

class CallVoice
{
    public static function readableLines(iterable $turns): array
    {
        $lines = [];
        foreach ($turns as $turn) {
            $text = trim((string) data_get($turn, 'text'));
            if ($text === '' || str_starts_with($text, '__FLOW_STATE__:')) {
                continue;
            }
            while ($text !== '') {
                $length = 450;
                if (mb_strlen($text) > $length) {
                    $space = mb_strrpos(mb_substr($text, 0, $length), ' ');
                    if ($space > 200) {
                        $length = $space;
                    }
                }
                $lines[] = ['speaker' => data_get($turn, 'speaker'), 'text' => mb_substr($text, 0, $length)];
                $text = trim(mb_substr($text, $length));
            }
        }

        return $lines;
    }

    public function narrate(string $text, string $speaker = 'agent', bool $preferLocalVoice = false): ?array
    {
        $customer = in_array(strtolower($speaker), ['customer', 'user', 'student', 'caller', 'human'], true);
        $voice = $customer ? 'eve' : 'ara';
        $plan = TranscriptDelivery::plan($text, $customer);
        $plain = $plan['plain'];
        if ($plain === '') return null;
        $expressive = $plan['expressive'];
        $speed = $plan['pace'];
        $key = trim((string) env('XAI_API_KEY', ''));
        $language = $this->language($text);
        if (! $preferLocalVoice && $key !== '' && $language !== 'od-IN') {
            try {
                $response = $this->http()->timeout(16)->withToken($key)->accept('audio/mpeg')
                    ->retry(2, 250, fn ($error) => $error instanceof \Illuminate\Http\Client\ConnectionException
                        || ($error instanceof \Illuminate\Http\Client\RequestException && $error->response->serverError()), throw: false)
                    ->post('https://api.x.ai/v1/tts', [
                        'voice_id' => $voice,
                        'language' => match ($language) {
                            'hi-IN' => 'hi',
                            'bn-IN' => 'bn',
                            default => 'auto',
                        },
                        'text' => $expressive,
                        'speed' => $speed,
                        'text_normalization' => true,
                        'output_format' => ['codec' => 'mp3', 'sample_rate' => 44100, 'bit_rate' => 128000],
                    ]);
                if ($response->ok() && str_starts_with((string) $response->header('Content-Type'), 'audio/') && $response->body() !== '') {
                    return [$response->body(), 'audio/mpeg', ucfirst($voice)];
                }
            } catch (\Illuminate\Http\Client\ConnectionException) {
                // Try the existing Indian-language speech provider.
            }
        }
        try {
            $pcm = $this->pcm($plain, $customer ? 'READER_CUSTOMER' : 'READER', 24000, $speed, $plan);
            return $pcm !== '' ? [$this->wav($pcm, 24000), 'audio/wav', $customer ? 'Rahul' : 'Priya'] : null;
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return null;
        }
    }

    public function forCall(Call $call): ?string
    {
        $lines = $call->turns
            ->reject(fn ($turn) => str_starts_with((string) $turn->text, '__FLOW_STATE__:'))
            ->map(fn ($turn) => [
                'speaker' => strtoupper((string) $turn->speaker) === 'STUDENT' ? 'STUDENT' : 'AGENT',
                'text' => trim((string) $turn->text),
            ])
            ->filter(fn ($turn) => $turn['text'] !== '')
            ->values();
        if ($lines->isEmpty() || trim((string) env('SARVAM_API_KEY', '')) === '') {
            return null;
        }

        $stamp = md5($lines->map(fn ($turn) => $turn['speaker'].':'.$turn['text'])->implode("\n").'|sarvam|priya|rahul|16000');
        $path = storage_path('app/call-voices/'.$call->id.'-'.$stamp.'.wav');
        if (is_file($path) && filesize($path) > 44) {
            return (string) file_get_contents($path);
        }

        $rate = 16000;
        $pcm = '';
        $gap = str_repeat("\0", (int) ($rate * 0.22) * 2);
        foreach ($this->chunks($lines->all()) as [$text, $speaker]) {
            $piece = $this->pcm($text, $speaker, $rate);
            if ($piece === '') {
                continue;
            }
            if ($pcm !== '') {
                $pcm .= $gap;
            }
            $pcm .= $piece;
        }
        if ($pcm === '') {
            return null;
        }

        $wav = $this->wav($pcm, $rate);
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        file_put_contents($path, $wav);

        return $wav;
    }

    private function chunks(array $lines): array
    {
        $groups = [];
        foreach ($lines as $line) {
            $last = count($groups) - 1;
            if ($last >= 0 && $groups[$last][1] === $line['speaker']) {
                $groups[$last][0][] = $line['text'];
            } else {
                $groups[] = [[$line['text']], $line['speaker']];
            }
        }

        $chunks = [];
        foreach ($groups as [$parts, $speaker]) {
            $text = '';
            foreach ($parts as $part) {
                $next = $text === '' ? $part : $text.' '.$part;
                if (mb_strlen($next) > 450 && $text !== '') {
                    $chunks[] = [$text, $speaker];
                    $text = $part;
                } else {
                    $text = $next;
                }
            }
            if ($text !== '') {
                $chunks[] = [mb_substr($text, 0, 450), $speaker];
            }
        }

        return $chunks;
    }

    private function pcm(string $text, string $speaker, int $rate, ?float $pace = null, ?array $plan = null): string
    {
        $key = trim((string) env('SARVAM_API_KEY', ''));
        if ($key === '') {
            return '';
        }
        $language = $this->language($text);
        $voice = match ($speaker) {
            'READER' => 'priya',
            'READER_CUSTOMER' => 'rahul',
            'STUDENT' => 'rahul',
            default => trim((string) env('SARVAM_SPEAKER', 'priya')),
        };
        if ($voice === '') {
            $voice = 'priya';
        }
        $response = $this->http()->withHeaders(['api-subscription-key' => $key])->post('https://api.sarvam.ai/text-to-speech', [
            'text' => $text,
            'language_code' => $language,
            'target_language_code' => $language,
            'speaker' => $voice,
            'model' => trim((string) env('SARVAM_TTS_MODEL', 'bulbul:v3')) ?: 'bulbul:v3',
            'pace' => $pace ?? ($language === 'od-IN' ? 0.95 : 1.05),
            ...($plan && env('SARVAM_TTS_MODEL', 'bulbul:v3') === 'bulbul:v3'
                ? ['pitch' => $plan['pitch'], 'temperature' => $plan['temperature']] : []),
            'enable_preprocessing' => true,
            'speech_sample_rate' => $rate,
        ]);
        if (! $response->ok()) {
            return '';
        }
        $encoded = $response->json('audios.0');
        if (! is_string($encoded) || $encoded === '') {
            return '';
        }
        $raw = base64_decode($encoded, true);

        return is_string($raw) ? $this->wavPcm($raw) : '';
    }

    private function language(string $text): string
    {
        if (preg_match('/[\x{0B00}-\x{0B7F}]/u', $text)) {
            return 'od-IN';
        }
        if (preg_match('/[\x{0900}-\x{097F}]/u', $text)) {
            return 'hi-IN';
        }

        return 'en-IN';
    }

    private function wavPcm(string $wav): string
    {
        if (! str_starts_with($wav, 'RIFF') || strlen($wav) < 44) {
            return $wav;
        }
        $offset = 12;
        $length = strlen($wav);
        while ($offset + 8 <= $length) {
            $id = substr($wav, $offset, 4);
            $size = unpack('V', substr($wav, $offset + 4, 4))[1];
            if ($id === 'data') {
                return substr($wav, $offset + 8, $size);
            }
            $offset += 8 + $size + ($size % 2);
        }

        return '';
    }

    private function wav(string $pcm, int $rate): string
    {
        $dataSize = strlen($pcm);

        return 'RIFF'.pack('V', 36 + $dataSize).'WAVE'
            .'fmt '.pack('VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16)
            .'data'.pack('V', $dataSize)
            .$pcm;
    }

    private function http()
    {
        $request = Http::timeout(45)->acceptJson();
        $bundle = storage_path('certs/cacert.pem');
        if (is_file($bundle)) {
            $request = $request->withOptions(['verify' => $bundle]);
        }

        return $request;
    }

}

