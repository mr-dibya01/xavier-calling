<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Setting;
use App\Services\Intake;
use Illuminate\Http\Request;

class PublicIntakeController extends Controller
{
    public function show(Request $request)
    {
        return view('public.enquire', [
            'source' => $request->query('source', 'website'),
            'referredByCode' => $request->query('ref'),
            'title' => 'Xavier enquiry',
            ...$this->contactLinks(),
        ]);
    }

    public function privacyPolicy()
    {
        return view('public.legal', [
            'active' => 'privacy',
            'title' => 'Privacy Policy',
            'college' => \App\Support\Desk::collegeName(),
            'city' => \App\Support\Desk::collegeCity(),
        ]);
    }

    public function terms()
    {
        return view('public.legal', [
            'active' => 'terms',
            'title' => 'Terms & Conditions',
            'college' => \App\Support\Desk::collegeName(),
            'city' => \App\Support\Desk::collegeCity(),
        ]);
    }

    public function qr()
    {
        $url = url('/enquire?source=qr');
        $options = new \chillerlan\QRCode\QROptions([
            'outputBase64' => false,
            'scale' => 6,
        ]);
        $svg = (new \chillerlan\QRCode\QRCode($options))->render($url);

        return view('public.qr', ['url' => $url, 'svg' => $svg, 'title' => 'Seminar QR']);
    }

    public function referral(string $code)
    {
        $owner = Lead::query()->where('referralCode', strtoupper($code))->first();

        return view('public.enquire', [
            'source' => 'referral',
            'referredByCode' => strtoupper($code),
            'referrer' => $owner?->name,
            'title' => 'Referral enquiry',
            ...$this->contactLinks(),
        ]);
    }

    /** @return array{callTel: string, whatsappUrl: string} */
    private function contactLinks(): array
    {
        $raw = (string) (Setting::query()->where('key', 'collegePhone')->value('value')
            ?: Setting::query()->where('key', 'exoPhone')->value('value')
            ?: '');
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        return [
            'callTel' => strlen($digits) >= 10 ? $digits : '',
            'whatsappUrl' => 'https://wa.me/918093000129',
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:80'],
            'course' => ['nullable', 'string', 'max:120'],
            'stream' => ['nullable', 'string', 'max:40'],
            'language' => ['nullable', 'in:OR,HI,EN,AUTO'],
            'source' => ['nullable', 'string', 'max:40'],
            'referredByCode' => ['nullable', 'string', 'max:12'],
        ]);
        if (! $request->boolean('consent')) {
            return back()->withErrors(['consent' => 'Tick the consent box so the college can call and message you.'])->withInput();
        }
        $result = Intake::receive([
            ...$data,
            'consent' => true,
            'appearing' => $request->boolean('appearing'),
            'parentDecision' => $request->boolean('parents') ? 'yes' : null,
            'intake' => '2026-27',
            'source' => $data['source'] ?: 'website',
        ]);
        if (! $result['ok']) {
            return back()->withErrors(['phone' => $result['error']])->withInput();
        }

        return view('public.thanks', [
            'created' => $result['created'],
            'title' => 'Enquiry received',
        ]);
    }
}
