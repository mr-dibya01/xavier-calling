@extends('layouts.app')
@php
    $categories = $articles->pluck('category')->filter()->unique()->sort()->values();
    $preview = function (?string $text, int $max = 140) {
        $clean = trim(preg_replace('/\s+/', ' ', (string) $text) ?? '');
        if (mb_strlen($clean) <= $max) {
            return $clean;
        }

        return rtrim(mb_substr($clean, 0, $max - 1)).'…';
    };
@endphp
@section('title-ico')
    <span class="page-head-ico know-head-ico">@include('partials.icon', ['name' => 'form'])</span>
@endsection
@section('top')
    <button class="know-ghost" type="button" onclick="document.getElementById('new-article').showModal()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
        Article
    </button>
    <button class="know-add" type="button" onclick="document.getElementById('new-course').showModal()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
        Course
    </button>
@endsection
@section('content')
<div class="know-board">
    @if (session('status'))
        <p class="asg-flash">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <p class="imp-alert">{{ $errors->first() }}</p>
    @endif

    <section class="know-hero">
        <div>
            <small>Priya&rsquo;s knowledge base</small>
            <h2>What Priya knows, word for word.</h2>
            <p>Courses first, then the answers she can give about campus, fees, hostel and documents. Everything saved here is what she says on the call &mdash; updates apply on the next turn.</p>
        </div>
        <div class="know-hero-stats">
            <div class="know-hero-side"><b>{{ $courses->count() }}</b><span>Courses</span></div>
            <div class="know-hero-side"><b>{{ $articles->count() }}</b><span>Answers</span></div>
            <div class="know-hero-side"><b>{{ $categories->count() }}</b><span>Categories</span></div>
        </div>
    </section>

    <section class="know-panel" id="know-courses">
        <div class="know-head-row">
            <div>
                <p class="know-sec-kicker">01 · Programmes</p>
                <h2>Courses</h2>
                <p>Name, length, seats, who can join, and the fee note Priya quotes on the call.</p>
            </div>
            <span class="know-count-pill">{{ $courses->count() }} live</span>
        </div>
        <div class="know-courses">
            @forelse ($courses as $course)
                @php $metaParts = array_filter([$course->duration, $course->seats ? $course->seats.' seats' : null]); @endphp
                <article class="know-course">
                    <div class="know-course-top">
                        <i>@include('partials.icon', ['name' => 'cap'])</i>
                        <div>
                            <strong>{{ $course->name }}</strong>
                            @if ($metaParts)<em>{{ implode(' · ', $metaParts) }}</em>@endif
                        </div>
                        @if ($course->intake)<span class="know-intake">{{ $course->intake }}</span>@endif
                    </div>
                    <p class="know-fee">{{ $course->fees }}</p>
                    <p class="know-elig">@include('partials.icon', ['name' => 'check'])<span>{{ $course->eligibility }}</span></p>
                    @if ($course->description)<p class="know-desc">{{ $preview($course->description, 160) }}</p>@endif
                    <div class="know-course-foot">
                        <button class="vis-open" type="button" onclick="document.getElementById('course-{{ $course->id }}').showModal()">Edit</button>
                    </div>
                </article>
                <dialog class="desk-dialog know-dialog" id="course-{{ $course->id }}">
                    <form method="post" action="/admin/knowledge/courses">
                        @csrf
                        <input type="hidden" name="id" value="{{ $course->id }}">
                        <header>
                            <span class="know-dialog-ico">@include('partials.icon', ['name' => 'cap'])</span>
                            <div><h2>{{ $course->name }}</h2><p>Edit course &mdash; Priya yehi details call par degi.</p></div>
                            <button type="button" onclick="this.closest('dialog').close()" aria-label="Close">×</button>
                        </header>
                        <label>Course<input name="name" value="{{ $course->name }}" required></label>
                        <label>Fees note<input name="fees" value="{{ $course->fees }}" placeholder="₹2,94,000 course fee. At admission: ₹34,000." required><small class="know-hint">Jaise call par bola jayega, bilkul waisa likho.</small></label>
                        <div class="know-field-row">
                            <label>Duration<input name="duration" value="{{ $course->duration }}" required></label>
                            <label>Seats<input name="seats" value="{{ $course->seats }}"></label>
                            <label>Intake<input name="intake" value="{{ $course->intake }}" required></label>
                        </div>
                        <label>Eligibility<input name="eligibility" value="{{ $course->eligibility }}" required></label>
                        <label>Description<textarea name="description" rows="4" required>{{ $course->description }}</textarea></label>
                        <button class="know-add" type="submit">Save course</button>
                    </form>
                </dialog>
            @empty
                <div class="rem-empty">
                    <span>@include('partials.icon', ['name' => 'cap'])</span>
                    <strong>No courses yet</strong>
                    <p>Add Bachelor and Diploma so Priya can name them on the call.</p>
                </div>
            @endforelse
            <button type="button" class="know-add-card" onclick="document.getElementById('new-course').showModal()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                <strong>Add course</strong>
                <small>Name, fees, eligibility aur seats ke saath naya programme jodo.</small>
            </button>
        </div>
    </section>

    <section class="know-panel" id="know-articles">
        <div class="know-head-row">
            <div>
                <p class="know-sec-kicker">02 · Answers Priya can say</p>
                <h2>Answers</h2>
                <p>Each card is one topic. The line under &ldquo;On the call&rdquo; is exactly what Priya can say.</p>
            </div>
            <span class="know-count-pill">{{ $articles->count() }} answers</span>
        </div>
        <div class="know-toolbar">
            <div class="rem-tabs" id="know-tabs">
                <button type="button" class="on" data-cat="">All <b>{{ $articles->count() }}</b></button>
                @foreach ($categories as $category)
                    <button type="button" data-cat="{{ strtolower($category) }}">{{ ucfirst($category) }} <b>{{ $articles->where('category', $category)->count() }}</b></button>
                @endforeach
            </div>
            <label class="know-search">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3-3"/></svg>
                <input id="know-q" type="search" placeholder="Search title or answer">
            </label>
        </div>
        <p class="know-count" id="know-count">{{ $articles->count() }} answers</p>
        <div class="know-articles" id="know-list">
            @forelse ($articles as $article)
                <article class="know-article" data-cat="{{ strtolower($article->category) }}" data-hay="{{ strtolower($article->title.' '.$article->category.' '.$article->body) }}">
                    <div class="know-article-top">
                        <em class="know-cat">{{ ucfirst($article->category) }}</em>
                        <button class="vis-open" type="button" onclick="document.getElementById('article-{{ $article->id }}').showModal()">Edit</button>
                    </div>
                    <strong>{{ $article->title }}</strong>
                    <div class="know-oncall">@include('partials.icon', ['name' => 'phone'])<span>On the call</span></div>
                    <p class="know-body">{{ $article->body }}</p>
                    @if (mb_strlen($article->body) > 220)
                        <button type="button" class="know-expand" aria-expanded="false">Read full</button>
                    @endif
                </article>
                <dialog class="desk-dialog know-dialog" id="article-{{ $article->id }}">
                    <form method="post" action="/admin/knowledge/articles">
                        @csrf
                        <input type="hidden" name="id" value="{{ $article->id }}">
                        <header>
                            <span class="know-dialog-ico">@include('partials.icon', ['name' => 'form'])</span>
                            <div><h2>{{ $article->title }}</h2><p>Edit answer &mdash; jo likha hai, wahi Priya bolegi.</p></div>
                            <button type="button" onclick="this.closest('dialog').close()" aria-label="Close">×</button>
                        </header>
                        <label>Title<input name="title" value="{{ $article->title }}" required></label>
                        <label>Category<input name="category" value="{{ $article->category }}" list="know-cat-list" required><small class="know-hint">Existing categories suggest honge; naya naam bhi likh sakte ho.</small></label>
                        <label>Answer<textarea name="body" rows="6" required>{{ $article->body }}</textarea><small class="know-hint">Yehi line Priya call par bolegi &mdash; bilkul waisa likho jaisa sunna chahte ho.</small></label>
                        <button class="know-add" type="submit">Save article</button>
                    </form>
                </dialog>
            @empty
                <div class="rem-empty">
                    <span>@include('partials.icon', ['name' => 'form'])</span>
                    <strong>No articles yet</strong>
                    <p>Add hostel, campus, and document notes for Priya.</p>
                </div>
            @endforelse
            <button type="button" class="know-add-card" onclick="document.getElementById('new-article').showModal()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                <strong>Add answer</strong>
                <small>Ek topic, ek saaf jawab &mdash; fees, hostel, documents, kuchh bhi.</small>
            </button>
        </div>
        <p class="know-none" id="know-none" hidden>No article matches that search.</p>
    </section>
</div>

<datalist id="know-cat-list">
    @foreach ($categories as $category)
        <option value="{{ $category }}">
    @endforeach
</datalist>

<dialog class="desk-dialog know-dialog" id="new-course">
    <form method="post" action="/admin/knowledge/courses">
        @csrf
        <header>
            <span class="know-dialog-ico">@include('partials.icon', ['name' => 'cap'])</span>
            <div><h2>New course</h2><p>Programme jodo &mdash; Priya ise call par naam se pukaregi.</p></div>
            <button type="button" onclick="this.closest('dialog').close()" aria-label="Close">×</button>
        </header>
        <label>Course<input name="name" required></label>
        <label>Fees note<input name="fees" placeholder="₹2,94,000 course fee. At admission: ₹34,000." required><small class="know-hint">Jaise call par bola jayega, bilkul waisa likho.</small></label>
        <div class="know-field-row">
            <label>Duration<input name="duration" required></label>
            <label>Seats<input name="seats"></label>
            <label>Intake<input name="intake" value="2026-27" required></label>
        </div>
        <label>Eligibility<input name="eligibility" required></label>
        <label>Description<textarea name="description" rows="4" required></textarea></label>
        <button class="know-add" type="submit">Add course</button>
    </form>
</dialog>
<dialog class="desk-dialog know-dialog" id="new-article">
    <form method="post" action="/admin/knowledge/articles">
        @csrf
        <header>
            <span class="know-dialog-ico">@include('partials.icon', ['name' => 'form'])</span>
            <div><h2>New article</h2><p>Ek topic jodo &mdash; Priya call par yehi jawab degi.</p></div>
            <button type="button" onclick="this.closest('dialog').close()" aria-label="Close">×</button>
        </header>
        <label>Title<input name="title" required></label>
        <label>Category<input name="category" value="general" list="know-cat-list" required><small class="know-hint">Existing categories suggest honge; naya naam bhi likh sakte ho.</small></label>
        <label>Answer<textarea name="body" rows="6" required></textarea><small class="know-hint">Yehi line Priya call par bolegi &mdash; bilkul waisa likho jaisa sunna chahte ho.</small></label>
        <button class="know-add" type="submit">Add article</button>
    </form>
</dialog>
<script>
(function () {
    const tabs = document.getElementById('know-tabs');
    const search = document.getElementById('know-q');
    const none = document.getElementById('know-none');
    const count = document.getElementById('know-count');
    const list = document.getElementById('know-list');
    const cards = Array.from(document.querySelectorAll('.know-article'));
    if (!tabs || !search) return;
    let cat = '';
    const show = function () {
        const q = search.value.trim().toLowerCase();
        let visible = 0;
        cards.forEach(function (card) {
            const okCat = !cat || card.dataset.cat === cat;
            const okQ = !q || (card.dataset.hay || '').includes(q);
            const on = okCat && okQ;
            card.hidden = !on;
            if (on) visible += 1;
        });
        if (none) none.hidden = visible > 0 || cards.length === 0;
        if (count) count.textContent = 'Showing ' + visible + ' of ' + cards.length + ' answers';
    };
    tabs.addEventListener('click', function (event) {
        const button = event.target.closest('button[data-cat]');
        if (!button) return;
        cat = button.getAttribute('data-cat') || '';
        tabs.querySelectorAll('button').forEach(function (item) { item.classList.toggle('on', item === button); });
        show();
    });
    search.addEventListener('input', show);
    list?.addEventListener('click', function (event) {
        const btn = event.target.closest('.know-expand');
        if (!btn) return;
        const card = btn.closest('.know-article');
        const open = card.classList.toggle('is-open');
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.textContent = open ? 'Show less' : 'Read full';
    });
    show();
})();
</script>
@endsection
