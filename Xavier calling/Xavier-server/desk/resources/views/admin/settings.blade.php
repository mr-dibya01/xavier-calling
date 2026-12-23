@extends('layouts.app')
@php
    $v = fn (string $key, string $fallback = '') => old($key, $map[$key] ?? $fallback);
    $name = $v('collegeName', 'Xavier Hotel Management');
    $city = $v('collegeCity', 'Bhubaneswar');
    $year = $v('academicYear', '2026-27');
    $start = (int) $v('callingStart', '9');
    $end = (int) $v('callingEnd', '20');
    $target = $v('admissionTarget', '160');
    $openChat = in_array((string) $v('voiceOpenChat', ''), ['1', 'true', 'on', 'yes'], true);
    $lang = $v('defaultLanguage', 'hi');
    $voice = $v('callVoice', 'priya');
    $field = $v('agentField', 'education');
    $langLabel = $lang === 'or' ? 'Odia' : ($lang === 'en' ? 'English' : 'Hindi');
    $voices = [
        'priya' => 'Priya · female',
        'anushka' => 'Anushka · female',
        'vidya' => 'Vidya · female',
        'neha' => 'Neha · female',
        'manisha' => 'Manisha · female',
        'ritu' => 'Ritu · female',
        'shubh' => 'Shubh · male',
        'aditya' => 'Aditya · male',
        'rahul' => 'Rahul · male',
        'kabir' => 'Kabir · male',
        'advait' => 'Advait · male',
        'arya' => 'Arya · male',
    ];
    $femaleVoices = array_filter($voices, fn ($label) => str_contains($label, 'female'));
    $maleVoices = array_filter($voices, fn ($label) => str_contains($label, 'male') && ! str_contains($label, 'female'));
    $voiceLabel = $voices[$voice] ?? 'Priya · female';
@endphp
@section('title-ico')
    <span class="page-head-ico">@include('partials.icon', ['name' => 'sliders'])</span>
@endsection
@section('content')
<form class="co2-board" id="settings-form" method="post" action="/admin/settings">
    @csrf

    {{-- Slim summary strip: current values at a glance, live-updated by JS --}}
    <div class="co2-strip" aria-label="Current settings summary">
        <div class="co2-strip-item">
            <span class="co2-ico is-green">@include('partials.icon', ['name' => 'clock'])</span>
            <span><small>Calling window</small><strong id="sumCall">{{ sprintf('%02d:00–%02d:00', $start, $end) }} IST</strong></span>
        </div>
        <div class="co2-strip-item">
            <span class="co2-ico is-amber">@include('partials.icon', ['name' => 'users'])</span>
            <span><small>Seat target</small><strong id="sumSeats">{{ $target }}</strong></span>
        </div>
        <div class="co2-strip-item">
            <span class="co2-ico is-violet">@include('partials.icon', ['name' => 'chat'])</span>
            <span><small>Call language</small><strong id="sumLang">{{ $langLabel }}</strong></span>
        </div>
        <div class="co2-strip-item">
            <span class="co2-ico is-blue">@include('partials.icon', ['name' => 'bot'])</span>
            <span><small>Call voice</small><strong id="sumVoice">{{ $voiceLabel }}</strong></span>
        </div>
    </div>

    <div class="co2-shell">
        <div class="co2-main">

            {{-- College profile --}}
            <section class="co2-card" id="s-profile">
                <div class="co2-card-h">
                    <span class="co2-ico is-blue">@include('partials.icon', ['name' => 'cap'])</span>
                    <div>
                        <h2>College profile</h2>
                        <p>Naam, sheher aur contact — wahi jo desk aur caller ko dikhta hai.</p>
                    </div>
                    <em class="co2-pill">Shown on the desk</em>
                </div>
                <div class="co2-grid2">
                    <label class="co2-field">
                        <span class="co2-lab">College name *</span>
                        <input id="f-name" name="collegeName" value="{{ $name }}" required>
                        <small class="co2-hint">Caller ko isi naam se college pehchanega.</small>
                    </label>
                    <label class="co2-field">
                        <span class="co2-lab">City *</span>
                        <input id="f-city" name="collegeCity" value="{{ $city }}" required>
                        <small class="co2-hint">Priya call par yahi sheher batayegi.</small>
                    </label>
                </div>
                <div class="co2-grid2">
                    <label class="co2-field">
                        <span class="co2-lab">Phone</span>
                        <input id="f-phone" type="tel" inputmode="tel" name="collegePhone" value="{{ $v('collegePhone') }}" placeholder="+91 98XXX XXXXX">
                        <small class="co2-hint">Counsellor callback ke liye number.</small>
                    </label>
                    <label class="co2-field">
                        <span class="co2-lab">Email</span>
                        <input id="f-email" type="email" name="collegeEmail" value="{{ $v('collegeEmail') }}" placeholder="admissions@college.edu">
                        <small class="co2-hint">Brochure/prospectus yahi se jayega.</small>
                    </label>
                </div>
                <div class="co2-grid2">
                    <label class="co2-field">
                        <span class="co2-lab">Website</span>
                        <input id="f-site" type="text" inputmode="url" name="collegeWebsite" value="{{ $v('collegeWebsite') }}" placeholder="https://www.college.edu">
                        <small class="co2-hint">Official website ka pura link.</small>
                    </label>
                    <label class="co2-field">
                        <span class="co2-lab">Academic year *</span>
                        <input id="f-year" name="academicYear" value="{{ $year }}" placeholder="2026-27" required>
                        <small class="co2-hint">Jis session ke liye admission chal raha hai.</small>
                    </label>
                </div>
                <label class="co2-field">
                    <span class="co2-lab">Street address</span>
                    <textarea id="f-address" name="collegeAddress" rows="2" placeholder="e.g. Plot 12, Samantarapur, Bhubaneswar — counsellor exact address confirm karega.">{{ $v('collegeAddress') }}</textarea>
                    <small class="co2-hint">Priya sirf sheher batati hai; pura pata counsellor deta hai.</small>
                </label>
            </section>

            {{-- Calling --}}
            <section class="co2-card" id="s-calling">
                <div class="co2-card-h">
                    <span class="co2-ico is-green">@include('partials.icon', ['name' => 'phone'])</span>
                    <div>
                        <h2>Calling</h2>
                        <p>Kin ghanto me call jayegi, kis number se, aur kis awaaz me.</p>
                    </div>
                    <em class="co2-pill is-live"><i></i>Live on the phone</em>
                </div>

                <p class="co2-sub">Calling hours</p>
                <div class="co2-window">
                    <div class="co2-window-track"><span id="winBar"></span></div>
                    <div class="co2-window-scale"><span>09:00</span><span>13:00</span><span>17:00</span><span>20:00</span></div>
                    <p id="winText"></p>
                </div>
                <div class="co2-grid2">
                    <label class="co2-field">
                        <span class="co2-lab">Calling starts *</span>
                        <select id="f-start" name="callingStart" required>
                            @for ($h = 9; $h <= 19; $h++)
                                <option value="{{ $h }}" @selected($start === $h)>{{ sprintf('%02d:00 IST', $h) }}</option>
                            @endfor
                        </select>
                    </label>
                    <label class="co2-field">
                        <span class="co2-lab">Calling ends *</span>
                        <select id="f-end" name="callingEnd" required>
                            @for ($h = 10; $h <= 20; $h++)
                                <option value="{{ $h }}" @selected($end === $h)>{{ sprintf('%02d:00 IST', $h) }}</option>
                            @endfor
                        </select>
                    </label>
                </div>

                <p class="co2-sub">Caller identity</p>
                <div class="co2-grid2">
                    <label class="co2-field">
                        <span class="co2-lab">Caller ID</span>
                        <input id="f-caller" type="tel" inputmode="tel" name="exoPhone" value="{{ $v('exoPhone') }}" placeholder="Exotel CLI number">
                        <small class="co2-hint">Student ke phone par yahi number dikhega.</small>
                    </label>
                    <label class="co2-field">
                        <span class="co2-lab">Default call language *</span>
                        <select id="f-lang" name="defaultLanguage" required>
                            <option value="or" @selected($lang === 'or')>Odia</option>
                            <option value="hi" @selected($lang === 'hi')>Hindi</option>
                            <option value="en" @selected($lang === 'en')>English</option>
                        </select>
                        <small class="co2-hint">Pehli call isi bhasha me shuru hogi.</small>
                    </label>
                </div>

                <p class="co2-sub">Voice &amp; agent</p>
                <div class="co2-grid2">
                    <label class="co2-field">
                        <span class="co2-lab">Call voice *</span>
                        <select id="f-voice" name="callVoice" required>
                            <optgroup label="Female voices">
                                @foreach ($femaleVoices as $id => $label)
                                    <option value="{{ $id }}" @selected($voice === $id)>{{ $label }}</option>
                                @endforeach
                            </optgroup>
                            <optgroup label="Male voices">
                                @foreach ($maleVoices as $id => $label)
                                    <option value="{{ $id }}" @selected($voice === $id)>{{ $label }}</option>
                                @endforeach
                            </optgroup>
                        </select>
                        <small class="co2-hint">Priya isi awaaz me baat karegi.</small>
                    </label>
                    <label class="co2-field">
                        <span class="co2-lab">Agent field *</span>
                        <input id="f-field" name="agentField" value="{{ $field }}" placeholder="education" required>
                        <small class="co2-hint">System me agent type — aam taur par <b>education</b> hi rehta hai.</small>
                    </label>
                </div>

                <label class="co2-toggle">
                    <input id="f-openchat" type="checkbox" name="voiceOpenChat" value="1" @checked($openChat)>
                    <span>
                        <strong>Hide admission questions</strong>
                        <small>Priya answers what the caller asks. The name, class and visit form stays off.</small>
                    </span>
                </label>
            </section>

            {{-- Admissions --}}
            <section class="co2-card" id="s-admit">
                <div class="co2-card-h">
                    <span class="co2-ico is-amber">@include('partials.icon', ['name' => 'chart'])</span>
                    <div>
                        <h2>Admissions</h2>
                        <p>Is season ka target aur roz ka kharcha.</p>
                    </div>
                    <em class="co2-pill">This season</em>
                </div>
                <div class="co2-grid2">
                    <label class="co2-field">
                        <span class="co2-lab">Seat target *</span>
                        <input id="f-target" type="number" name="admissionTarget" min="1" max="5000" value="{{ $target }}" required>
                        <small class="co2-hint">Total seats jo is saal bharni hain.</small>
                    </label>
                    <label class="co2-field">
                        <span class="co2-lab">Ad spend for today</span>
                        <span class="co2-prefix">
                            <span aria-hidden="true">₹</span>
                            <input id="f-spend" type="number" name="adSpend" min="0" step="1" value="{{ $v('adSpend') }}" placeholder="0">
                        </span>
                        <small class="co2-hint">Aaj ka kharcha — sirf aaj ke liye likho.</small>
                    </label>
                </div>
            </section>

                {{-- Links --}}
                <section class="co2-card" id="s-links">
                    <div class="co2-card-h">
                        <span class="co2-ico is-violet">@include('partials.icon', ['name' => 'file'])</span>
                        <div>
                            <h2>Links</h2>
                            <p>Brochure aur videos — sirf “haan” bolne ke baad jayenge.</p>
                        </div>
                        <em class="co2-pill">Sent only after a yes</em>
                    </div>
                    <div class="co2-links">
                        <div class="co2-link">
                            <span class="co2-ico is-amber">@include('partials.icon', ['name' => 'file'])</span>
                            <div class="co2-link-body">
                                <span class="co2-lab">Brochure <em class="co2-kind">PDF</em></span>
                                <div class="co2-linkrow">
                                    <input name="brochureUrl" type="text" inputmode="url" value="{{ $v('brochureUrl') }}" placeholder="/docs/college-brochure.pdf">
                                    <a class="co2-open" data-open="brochureUrl" href="#" target="_blank" rel="noopener">Open</a>
                                </div>
                                <small class="co2-hint">College prospectus — courses, fees, campus photos.</small>
                            </div>
                        </div>
                        <div class="co2-link">
                            <span class="co2-ico is-violet">@include('partials.icon', ['name' => 'form'])</span>
                            <div class="co2-link-body">
                                <span class="co2-lab">Course catalog <em class="co2-kind">PDF</em></span>
                                <div class="co2-linkrow">
                                    <input name="catalogUrl" type="text" inputmode="url" value="{{ $v('catalogUrl') }}" placeholder="/docs/college-course-catalog.pdf">
                                    <a class="co2-open" data-open="catalogUrl" href="#" target="_blank" rel="noopener">Open</a>
                                </div>
                                <small class="co2-hint">Every programme, duration, eligibility and fees.</small>
                            </div>
                        </div>
                        <div class="co2-link">
                            <span class="co2-ico is-blue">@include('partials.icon', ['name' => 'cap'])</span>
                            <div class="co2-link-body">
                                <span class="co2-lab">Placement video <em class="co2-kind">YouTube</em></span>
                                <div class="co2-linkrow">
                                    <input name="placementVideoUrl" type="text" inputmode="url" value="{{ $v('placementVideoUrl') }}" placeholder="https://youtu.be/…">
                                    <a class="co2-open" data-open="placementVideoUrl" href="#" target="_blank" rel="noopener">Open</a>
                                </div>
                                <small class="co2-hint">Where students work — hotels, cruises, airlines.</small>
                                <div class="co2-thumb" data-thumb="placementVideoUrl" hidden><img alt="Placement video preview"><span>Placement video</span></div>
                            </div>
                        </div>
                        <div class="co2-link">
                            <span class="co2-ico is-green">@include('partials.icon', ['name' => 'pin'])</span>
                            <div class="co2-link-body">
                                <span class="co2-lab">Campus video <em class="co2-kind">YouTube</em></span>
                                <div class="co2-linkrow">
                                    <input name="videoUrl" type="text" inputmode="url" value="{{ $v('videoUrl') }}" placeholder="https://youtu.be/…">
                                    <a class="co2-open" data-open="videoUrl" href="#" target="_blank" rel="noopener">Open</a>
                                </div>
                                <small class="co2-hint">Campus tour — kitchens, labs, hostel and classrooms.</small>
                                <div class="co2-thumb" data-thumb="videoUrl" hidden><img alt="Campus video preview"><span>Campus video</span></div>
                            </div>
                        </div>
                    </div>
                    <p class="co2-links-foot">Yahan ke links WhatsApp message me jaate hai — sirf tab jab student “haan” bole. Test karne ke liye <b>Open</b> dabao.</p>
                </section>

            {{-- Notes Priya uses --}}
            <section class="co2-card" id="s-notes">
                <div class="co2-card-h">
                    <span class="co2-ico is-blue">@include('partials.icon', ['name' => 'form'])</span>
                    <div>
                        <h2>Notes Priya uses</h2>
                        <p>Short spoken copy — chhoti line likho, lamba paragraph nahi.</p>
                    </div>
                    <em class="co2-pill">Short spoken copy</em>
                </div>
                <p class="co2-notebox">Exact fees still come from Knowledge. This page does not collect payment.</p>

                <p class="co2-sub">Paise related</p>
                <div class="co2-grid2">
                    <label class="co2-field">
                        <span class="co2-lab">Fee note</span>
                        <textarea name="feeSummary" rows="3" placeholder="e.g. Fees saal me lagbhag… hai, counsellor pura breakdown dega.">{{ $v('feeSummary') }}</textarea>
                    </label>
                    <label class="co2-field">
                        <span class="co2-lab">Scholarship note</span>
                        <textarea name="scholarshipNote" rows="3" placeholder="e.g. Merit scholarship ke liye class me…% chahiye.">{{ $v('scholarshipNote') }}</textarea>
                    </label>
                </div>

                <p class="co2-sub">Campus life</p>
                <div class="co2-grid2">
                    <label class="co2-field">
                        <span class="co2-lab">Hostel note</span>
                        <textarea name="hostelSummary" rows="3" placeholder="e.g. Boys aur girls ke alag hostel campus ke andar hain…">{{ $v('hostelSummary') }}</textarea>
                    </label>
                    <label class="co2-field">
                        <span class="co2-lab">Events note</span>
                        <textarea name="eventsNote" rows="3" placeholder="e.g. Har saal food festival aur cultural fest hota hai…">{{ $v('eventsNote') }}</textarea>
                    </label>
                    <label class="co2-field co2-span2">
                        <span class="co2-lab">Alumni story</span>
                        <textarea name="alumniStory" rows="2" placeholder="e.g. Ek purani student ab… me kaam karti hai.">{{ $v('alumniStory') }}</textarea>
                    </label>
                </div>

                <p class="co2-sub">Admission day</p>
                <div class="co2-grid2">
                    <label class="co2-field">
                        <span class="co2-lab">Admitted welcome</span>
                        <textarea name="welcomeBody" rows="3" placeholder="e.g. Badhai ho! Aapka admission confirm ho gaya hai…">{{ $v('welcomeBody') }}</textarea>
                    </label>
                    <label class="co2-field">
                        <span class="co2-lab">Document list</span>
                        <textarea name="documentList" rows="3" placeholder="e.g. 10th/12th marksheet, photo, Aadhaar…">{{ $v('documentList') }}</textarea>
                    </label>
                </div>
            </section>
        </div>

        {{-- Sticky rail: live caller preview + section nav --}}
        <aside class="co2-rail">
            <div class="co2-preview">
                <div class="co2-preview-h">
                    <span><i class="co2-live-dot"></i>Caller preview</span>
                    <em>Live</em>
                </div>
                <img class="co2-crest" src="/images/crest.png?v=2" alt="Xavier crest">
                <h3 id="pvName">{{ $name }}</h3>
                <p class="co2-pv-city" id="pvCity">{{ $city }} · academic year {{ $year }}</p>
                <div class="co2-pv-row">
                    <span class="co2-pv-ico">@include('partials.icon', ['name' => 'phone'])</span>
                    <span id="pvCall">{{ sprintf('%02d:00–%02d:00 IST', $start, $end) }} · {{ $langLabel }}</span>
                </div>
                <div class="co2-pv-row">
                    <span class="co2-pv-ico">@include('partials.icon', ['name' => 'bot'])</span>
                    <span id="pvVoice">{{ $voiceLabel }}</span>
                </div>
                <div class="co2-pv-row">
                    <span class="co2-pv-ico">@include('partials.icon', ['name' => 'pin'])</span>
                    <span id="pvCaller">{{ $v('exoPhone') ?: 'Caller ID abhi set nahi' }}</span>
                </div>
                <div class="co2-pv-script">
                    <small>Priya caller ko bolegi</small>
                    <p id="pvScript"></p>
                </div>
                <div class="co2-pv-pills">
                    <span>Seats: <b id="pvSeats">{{ $target }}</b></span>
                    <span>Language: <b id="pvLang">{{ $langLabel }}</b></span>
                </div>
            </div>

            <nav class="co2-nav" aria-label="Settings sections">
                <a href="#s-profile" data-sec="s-profile" class="active"><span class="co2-nav-ico">@include('partials.icon', ['name' => 'cap'])</span>College profile</a>
                <a href="#s-calling" data-sec="s-calling"><span class="co2-nav-ico">@include('partials.icon', ['name' => 'phone'])</span>Calling</a>
                <a href="#s-admit" data-sec="s-admit"><span class="co2-nav-ico">@include('partials.icon', ['name' => 'chart'])</span>Admissions</a>
                <a href="#s-links" data-sec="s-links"><span class="co2-nav-ico">@include('partials.icon', ['name' => 'file'])</span>Links</a>
                <a href="#s-notes" data-sec="s-notes"><span class="co2-nav-ico">@include('partials.icon', ['name' => 'form'])</span>Notes Priya uses</a>
            </nav>

            <div class="co2-rail-note">
                <strong>Save karne se pehle</strong>
                <p>Yahan ki settings turant desk aur Priya ki calls par lag jayengi. Galti ho to Reset daba kar wapas purani values par aa sakte ho.</p>
            </div>
        </aside>
    </div>

    {{-- Sticky save bar --}}
    <div class="co2-savebar">
        <span class="co2-save-status"><i></i><span id="dirtyText">No unsaved changes</span></span>
        <span class="co2-save-note">College profile · Calling · Admissions · Priya notes</span>
        <button class="co2-reset" type="button" id="co2Reset">Reset</button>
        <button class="co2-savebtn" type="submit">Save settings</button>
    </div>
</form>
@endsection

@section('scripts')
<script>
(function () {
    var form = document.getElementById('settings-form');
    if (!form) return;
    var $ = function (id) { return document.getElementById(id); };
    var pad = function (n) { return String(n).padStart(2, '0'); };
    var pct = function (h) { return Math.max(0, Math.min(100, ((h - 9) / 11) * 100)); };

    function update() {
        var name = ($('f-name').value.trim() || 'Xavier Hotel Management');
        var city = ($('f-city').value.trim() || '—');
        var year = ($('f-year').value.trim() || '—');
        var start = parseInt($('f-start').value, 10) || 9;
        var end = parseInt($('f-end').value, 10) || 20;
        var lang = $('f-lang').selectedOptions[0] ? $('f-lang').selectedOptions[0].textContent : 'Hindi';
        var voiceText = $('f-voice').selectedOptions[0] ? $('f-voice').selectedOptions[0].textContent : '';
        var voiceName = voiceText.split('·')[0].trim();
        var caller = $('f-caller').value.trim();

        $('sumCall').textContent = pad(start) + ':00–' + pad(end) + ':00 IST';
        $('sumSeats').textContent = $('f-target').value || '—';
        $('sumLang').textContent = lang;
        $('sumVoice').textContent = voiceText || '—';

        $('pvName').textContent = name;
        $('pvCity').textContent = city + ' · academic year ' + year;
        $('pvCall').textContent = pad(start) + ':00–' + pad(end) + ':00 IST · ' + lang;
        $('pvVoice').textContent = voiceText;
        $('pvCaller').textContent = caller ? ('Caller ID: ' + caller) : 'Caller ID abhi set nahi';
        $('pvSeats').textContent = $('f-target').value || '—';
        $('pvLang').textContent = lang;
        $('pvScript').textContent = $('f-openchat').checked
            ? 'Namaste, main Priya hoon — ' + name + ', ' + city + ' se. Aap kya jaanna chahenge? Courses, fees ya hostel — jo poochna hai, pooch lijiye.'
            : 'Namaste, main Priya hoon — ' + name + ' se. Kya main aapka naam, class aur campus visit ki jaankari le lu?';

        var bar = $('winBar');
        bar.style.left = pct(start) + '%';
        bar.style.width = Math.max(4, pct(end) - pct(start)) + '%';
        $('winText').textContent = 'Priya roz subah ' + pad(start) + ':00 se raat ' + pad(end) + ':00 ke beech me ' + lang + ' me ' + voiceName + ' ki awaaz me call karegi.';

        syncLinks();
    }

    function ytId(url) {
        var m = String(url || '').match(/(?:youtu\.be\/|v=|\/embed\/|shorts\/)([A-Za-z0-9_-]{6,})/);
        return m ? m[1] : '';
    }

    function syncLinks() {
        form.querySelectorAll('.co2-open[data-open]').forEach(function (a) {
            var input = form.querySelector('[name="' + a.dataset.open + '"]');
            var v = input ? input.value.trim() : '';
            a.href = v || '#';
            a.classList.toggle('is-off', !v);
        });
        form.querySelectorAll('.co2-thumb[data-thumb]').forEach(function (box) {
            var input = form.querySelector('[name="' + box.dataset.thumb + '"]');
            var id = ytId(input ? input.value : '');
            var img = box.querySelector('img');
            if (id) {
                img.src = 'https://i.ytimg.com/vi/' + id + '/hqdefault.jpg';
                box.hidden = false;
            } else {
                img.removeAttribute('src');
                box.hidden = true;
            }
        });
    }

    function markDirty() {
        form.classList.add('is-dirty');
        $('dirtyText').textContent = 'Unsaved changes — Save dabana na bhulein';
    }

    form.addEventListener('input', function () { update(); markDirty(); });
    form.addEventListener('change', function () { update(); markDirty(); });
    $('co2Reset').addEventListener('click', function () {
        form.reset();
        form.classList.remove('is-dirty');
        $('dirtyText').textContent = 'No unsaved changes';
        update();
    });
    update();

    // Section nav: highlight the section currently in view
    var links = document.querySelectorAll('.co2-nav a[data-sec]');
    if ('IntersectionObserver' in window) {
        var spy = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    links.forEach(function (a) { a.classList.toggle('active', a.dataset.sec === entry.target.id); });
                }
            });
        }, { rootMargin: '-30% 0px -55% 0px' });
        ['s-profile', 's-calling', 's-admit', 's-links', 's-notes'].forEach(function (id) {
            var el = $(id);
            if (el) spy.observe(el);
        });
    }
})();
</script>
@endsection
