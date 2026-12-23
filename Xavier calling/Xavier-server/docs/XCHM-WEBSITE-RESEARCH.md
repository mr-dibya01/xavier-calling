# XCHM Website Research — Facts & Gaps

Source: https://www.xchm.in/ (SPA; researched page-by-page in browser on 22 Dec 2026)
Pages covered: `/`, `/about`, `/academics`, `/admission/bhm`, `/admission/mhm`, `/admission/diploma`,
`/admission/pg-diploma`, `/placement`, `/career`, `/campus-life`, `/contact`, `/entrance-test`,
`/visit`, `/milestones`, `/student`, `/blog`, `/blog/placement-guide`, `/gallery`, FAQ, footer.
Broken on live site: `/admission`, `/admission/apply`, `/register` (LiteSpeed 404 / "Course Not Found").

## 1. Identity

| Fact | Website value |
|---|---|
| Name | Xavier College of Hotel Management (XCHM) |
| Established | 2006 |
| Affiliation | Permanently affiliated to Utkal University of Culture (BHM, MHM) |
| Positioning | "Eastern India's #1 Hotel Management College", "Premier Institution for Hotel Management in Odisha" |
| Claims | 100% placement record; 4 times University Gold Medal winners; Best Placement Provider in Eastern India (India Today Report); 10,000+ alumni |
| Mission | Balance academic theory with rigorous practical training |
| Founder body | Xavier Educational & Charitable Society |

## 2. Campuses & contact

| Location | Address |
|---|---|
| Cuttack Campus (main) | Kandarpur, Cuttack, Odisha 754100 |
| Corporate Office | DRMS Villa, Second Floor, Link Rd, Cuttack, Odisha 753012 |
| Bhubaneswar Campus | Saheed Nagar, Bhubaneswar, Odisha 751007 |
| Berhampur Campus | Berhampur, Odisha 760008 |

Phones: +91 94397-03145 (Cuttack), +91 94397-03146 (Bhubaneswar), +91 94397-03147 (Berhampur), +91 8895-165-171 (Campus)
Email: admission@xchm.in · Website: https://www.xchm.in
Contact form departments: Admissions, Placement, General Inquiry, Technical Support.

## 3. Programmes

| Programme | Duration (site) | Level | Eligibility (site) | Highlights |
|---|---|---|---|---|
| MHM — Master in Hotel Management | 2 years (4 semesters) | PG degree, Utkal University of Culture | Bachelor's in any stream | Strategic management, research/dissertation, 100% placement support |
| BHM — Bachelor in Hotel Management | **conflict**: detail page "3 Years (6 Semesters)"; entrance-test page & homepage "4 Year / four-year degree" | UG degree (after 10+2), Utkal University of Culture | 10+2 any stream, **min 45%** (detail page), must qualify XCHM Entrance Test | 65% practical, 2 compulsory internships of 6 months each |
| PG Diploma in Hotel Management | **conflict**: spec "1.6 Year"; text "1 Year / 12 months" | Autonomous PG Diploma | Bachelor's in any stream | Fast-track, F&B / Rooms / Sales |
| Diploma in Hotel Management (DHM) | 18 months | Autonomous Diploma | 10th or 12th, any stream | 75%+ practical; entry-level roles |

Career outcomes listed: hotels (management trainee, F&B, front office, housekeeping, kitchen), cruise lines, airline catering, QSR, facility supervisor, entrepreneurship.

## 4. Academics & facilities

- 60% practical / 40% theory (BHM detail: 65% practical).
- Departments: Food Production & Patisserie, F&B Service, Front Office & Reservations, Accommodation Operations, Management Studies.
- 35+ faculty (industry veterans, master chefs, academic scholars).
- Infrastructure: Advanced Training Kitchen, Model Guest Room, Training Restaurant & Bar, Computer Lab (Opera/Fidelio PMS), Digital Library.
- Certifications: HACCP, Wine & Spirits, Opera PMS.

## 5. Placements

- 100% placement assurance (FAQ / homepage); 98% placement rate last 3 years (/placement page).
- Highest CTC: website shows placeholder "₹X LPA" (not filled — do not quote).
- 50+ recruiting brands; 100% internship secured.
- Partners named: Taj, Oberoi, ITC, Marriott, Hilton, Hyatt.
- 4-step pathway: readiness workshops → internship facilitation → campus drives → post-placement mentorship.
- Alumni testimonials: Rohan Swain (Taj), Priya Padhi (Marriott), Amit Behera (Hilton), Jayjit Kumar (Hyatt).

## 6. Campus life

- Hostel: separate, secure boys & girls hostels near campus; dining, Wi-Fi, recreational areas, 24/7 security.
- Clubs: Culinary Club, Cultural Society, Hospitality Quiz, Community Service, Student Council, Sports.
- Activities: hotel visits, food festivals, study tours (national/global), health camps, annual day.

## 7. Admissions process (as published)

- XCHM Entrance Test required for BHM (and MHM/PGD/DHM entry via "Register for Entrance Test").
- Online application / register page is broken on the live site (`/register` → "Course Not Found").
- Documents (from app's existing list, not on site): 10th marksheet, 12th marksheet/admit card, TC, 4 passport photos, Aadhaar.

## 8. Gaps: website vs app

### Missing in app (safe to add from website)
1. `course` table has only **2** rows (BHM, Diploma). **MHM** and **PG Diploma** are missing even though `resources/admissions/fees.json` prices all four (₹1,64,000 / ₹2,94,000 / ₹94,000 / ₹84,000).
2. No knowledge article for: **affiliation/recognition (Utkal University of Culture, est. 2006)**, **entrance test**, **placements numbers/brands**, **internships (2×6 months)**, **faculty & facilities**, **certifications (HACCP, Opera PMS)**, **campus locations & phones**, **programme comparison (MHM/BHM/PGD/DHM)**.
3. `collegeCity` = "Bhubaneswar" and agent prompt says "in Bhubaneswar" — website's **main campus is Cuttack** (Kandarpur); Bhubaneswar is a branch campus (Saheed Nagar).
4. `collegeName` = "Xavier Hotel Management" — official name is **Xavier College of Hotel Management**.
5. `collegePhone` only one number — website lists four.
6. `scholarshipNote` says ">80% in 12th" — website says "scholarships up to ₹1 lakh for eligible students"; `fees.json` merit slab is ₹33,000 (70% MHM / 60% others).
7. `alumniStory` thin — website: 10,000+ alumni, Taj/Oberoi/Marriott/ITC, 4× gold medals.
8. `placementVideoUrl`, `videoUrl` present; `eventsNote` empty (used by WhatsApp "events" kit).

### Conflicts needing a decision (call-facing facts)
| Fact | Website | App now |
|---|---|---|
| BHM duration | 3 yrs (detail page) **vs** 4 yrs (entrance-test + homepage) | 3 years everywhere (course row, fees.json label, prompt examples) |
| PG Diploma duration | 1 yr text **vs** "1.6 Year" spec | no course row |
| Diploma duration | 18 months | "1 year" |
| BHM eligibility | 10+2 any stream, **45%**, entrance test | "12th any stream, at least 50%" |
| MHM/PGD seats | not published | not set |
| Placement on call | 100% / 98%, 50+ brands | "counsellor shares placement note; no salary" |
| Scholarship | "up to ₹1 lakh" | ₹33,000 merit slab, note says >80% |
| Campus city | Cuttack (main) | Bhubaneswar |
| Calling hours | n/a | DB has `callingStart=0`, `callingEnd=24` — fails the app's own 9–20 validation on next save |

### Website bugs worth telling the college
- `/admission`, `/admission/apply` and `/register` are 404 / broken; `/admission` is linked from nav.
- Placement "Highest CTC" still shows `₹X LPA`.
- BHM duration stated as both 3 and 4 years; PG Diploma as both 1 and 1.6 years.
- Blog listing shows 2025 dates; the post itself says 2024.

## 9. Where knowledge lives in the app

| Store | File / table | Used by |
|---|---|---|
| College settings | `Setting` table (25 keys) | prompts, WhatsApp, desk UI |
| Fee sheet | `desk/resources/admissions/fees.json` | `CourseFees` → MoVoice `feeInstructions`, WhatsApp fee replies |
| Agent persona | `desk/resources/admissions/romi-voice.txt` | MoVoice `conversationStyle` |
| Courses | `course` table | admin Knowledge page, Flutter `/api/courses`, agent course briefs |
| FAQ articles | `knowledgearticle` table | admin Knowledge page, agent knowledge |
| Local voice agent | `packages/agent/src/hotel-knowledge.ts` | Exotel/Sarvam browser voice bot (hardcoded fallbacks) |
