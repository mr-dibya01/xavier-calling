<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\Setting;
use App\Support\Desk;

class Copy
{
    public static function feeNote(): string
    {
        $text = trim(Setting::value('feeSummary'));

        return $text !== '' ? $text : 'A counsellor shares the approved fee sheet. This message is not a payment link.';
    }

    public static function hostelNote(): string
    {
        $text = trim(Setting::value('hostelSummary'));

        return $text !== '' ? $text : 'Hostel details are confirmed by a counsellor on a campus visit.';
    }

    public static function videoLine(): string
    {
        $url = self::publicUrl(Setting::value('videoUrl'));

        return $url !== '' ? "Campus video: {$url}" : 'The campus video link is shared by the counsellor.';
    }

    /**
     * Links saved as app paths (for example /docs/brochure.pdf) become full URLs
     * before they are sent to a student on WhatsApp.
     */
    public static function publicUrl(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }

        return str_starts_with($url, '/') && ! str_starts_with($url, '//') ? url($url) : $url;
    }

    public static function brochureLine(): string
    {
        $url = self::publicUrl(Setting::value('brochureUrl'));

        return $url !== '' ? "Brochure: {$url}" : 'The brochure is shared by the counsellor.';
    }

    public static function isPlaceholderName(?string $name): bool
    {
        $raw = trim((string) $name);
        if ($raw === '' || str_starts_with($raw, '~')) {
            return true;
        }
        $clean = strtolower(trim((string) preg_replace('/^[^a-zA-Z]+|[^a-zA-Z]+$/', '', $raw)));

        return $clean === '' || strlen($clean) < 2 || in_array($clean, [
            'whatsapp student', 'new student', 'inbound caller', 'lab caller', 'student',
            'unknown', 'there', 'mr', 'mrs', 'ms', 'miss', 'sir', 'madam', 'mam',
        ], true);
    }

    public static function kitBody(string $item, ?Lead $lead = null): ?string
    {
        $rawName = trim((string) ($lead->name ?? ''));
        $forStudent = self::isPlaceholderName($rawName) ? '' : " for {$rawName}";
        $college = Desk::collegeName();
        if ($item === 'brochure') {
            $url = self::publicUrl(Setting::value('brochureUrl'));

            return $url !== '' ? "📄 {$college} Brochure{$forStudent}: {$url}" : null;
        }
        if ($item === 'catalog') {
            $url = self::publicUrl(Setting::value('catalogUrl'));

            return $url !== '' ? "📘 {$college} Course Catalog{$forStudent}: {$url}" : null;
        }
        if ($item === 'events') {
            $note = trim(Setting::value('eventsNote'));

            return $note !== '' ? "📅 Upcoming Events at {$college}: {$note}" : null;
        }

        return null;
    }

    public static function placementVideoLine(): string
    {
        $url = self::publicUrl(Setting::value('placementVideoUrl'));

        return $url !== '' ? "Placement video: {$url}" : 'The placement video is shared by the counsellor.';
    }

    public static function forLead(string $template, ?Lead $lead = null): string
    {
        $name = $lead->name ?? 'there';
        $college = Desk::collegeName();
        $hours = Desk::callingWindow();
        $fee = self::feeNote();
        $hostel = self::hostelNote();

        return match ($template) {
            'welcome' => "Namaste {$name}. This is {$college}.",
            'brochure' => "Courses, campus, and facilities at {$college}. ".self::brochureLine(),
            'placement-video' => "Hotel and cruise career stories from {$college}. ".self::placementVideoLine(),
            'fee-overview' => self::feeNote().' This is not a payment.',
            'missed' => "Sorry we missed your call about {$college}. The next call is in the open hours, {$hours}. This is not a payment link.",
            'post-call' => "Thank you for the call. {$fee} {$hostel} ".self::videoLine(),
            'nurture-1' => 'Campus video and a free visit. Reply or tap visit and a counsellor will call. '.self::videoLine().' This is not a payment link.',
            'nurture-2' => trim(Setting::value('alumniStory')) ?: "An alumni note from {$college}. A counsellor can share the full story on a campus visit.",
            'nurture-5' => trim(Setting::value('scholarshipNote')) ?: 'Scholarship notes are confirmed by a counsellor from the approved sheet. This is not a payment link.',
            'nurture-7' => "A note for parents: the counsellor explains the programme, hostel, and a free campus visit. {$fee}",
            'nurture-10', 'nurture-15', 'nurture-20', 'nurture-30' => "Reminder from {$college}. A counsellor can book a free campus visit in calling hours, {$hours}. This is not a payment link.",
            'visit-day' => 'Your campus visit is tomorrow. A counsellor will confirm the time. This is not a payment link.',
            'visit-hour' => 'Your campus visit is in about two hours. This is not a payment link.',
            'admitted' => trim(Setting::value('welcomeBody')) ?: "Welcome to {$college}, {$name}. A counsellor will share the joining checklist and document list. This is not a payment link.",
            'documents' => trim(Setting::value('documentList')) ?: 'Document reminder: 10th and 12th marksheets, a photo, a government ID, and a transfer certificate. A counsellor confirms the list.',
            'fees-scholarship' => "{$fee} Scholarship notes are confirmed by a counsellor from the approved sheet. This WhatsApp note is not a payment.",
            'hot-alert' => "{$name} is a hot lead. Please call during {$hours} and confirm the campus visit. Do not send a payment link.",
            default => "{$college} update for {$name}. A counsellor will confirm the details. This is not a payment link.",
        };
    }
}
