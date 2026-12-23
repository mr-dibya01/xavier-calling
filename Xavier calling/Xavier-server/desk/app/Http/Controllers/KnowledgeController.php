<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\KnowledgeArticle;
use App\Support\Desk;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class KnowledgeController extends Controller
{
    public function index()
    {
        return view('admin.knowledge', [
            'courses' => Course::query()->orderBy('name')->get(),
            'articles' => KnowledgeArticle::query()->orderBy('title')->get(),
        ]);
    }

    public function saveCourse(Request $request)
    {
        $data = $request->validate([
            'id' => ['nullable', 'string'],
            'name' => ['required', 'string', 'max:160', Rule::unique('Course', 'name')->ignore($request->input('id') ?: null)],
            'fees' => ['required', 'string', 'max:2000'],
            'eligibility' => ['required', 'string', 'max:2000'],
            'duration' => ['required', 'string', 'max:80'],
            'seats' => ['nullable', 'string', 'max:40'],
            'intake' => ['required', 'string', 'max:40'],
            'description' => ['required', 'string', 'max:4000'],
        ]);
        $row = [
            'name' => $data['name'],
            'fees' => $data['fees'],
            'eligibility' => $data['eligibility'],
            'duration' => $data['duration'],
            'seats' => $data['seats'] ?: null,
            'intake' => $data['intake'],
            'description' => $data['description'],
            'updatedAt' => Carbon::now(),
        ];
        if (! empty($data['id'])) {
            Course::query()->where('id', $data['id'])->update($row);
        } else {
            Course::query()->create(['id' => Desk::id(), ...$row]);
        }

        return back()->with('status', 'Course saved. The voice agent will use this on the next turn.');
    }

    public function saveArticle(Request $request)
    {
        $data = $request->validate([
            'id' => ['nullable', 'string'],
            'title' => ['required', 'string', 'max:160', Rule::unique('KnowledgeArticle', 'title')->ignore($request->input('id') ?: null)],
            'category' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:4000'],
        ]);
        $row = [
            'title' => $data['title'],
            'category' => $data['category'],
            'body' => $data['body'],
            'updatedAt' => Carbon::now(),
        ];
        if (! empty($data['id'])) {
            KnowledgeArticle::query()->where('id', $data['id'])->update($row);
        } else {
            KnowledgeArticle::query()->create(['id' => Desk::id(), ...$row]);
        }

        return back()->with('status', 'Knowledge article saved.');
    }
}
