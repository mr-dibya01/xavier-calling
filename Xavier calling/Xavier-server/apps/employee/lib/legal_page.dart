import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import 'theme.dart';

enum LegalTab { privacy, terms }

class _LegalSection {
  const _LegalSection({
    required this.icon,
    required this.title,
    required this.points,
  });

  final IconData icon;
  final String title;
  final List<String> points;
}

class LegalPage extends StatefulWidget {
  const LegalPage({super.key, this.initialTab = LegalTab.privacy});

  final LegalTab initialTab;

  @override
  State<LegalPage> createState() => _LegalPageState();
}

class _LegalPageState extends State<LegalPage> {
  late LegalTab activeTab;

  static const _privacySections = <_LegalSection>[
    _LegalSection(
      icon: Icons.folder_shared_outlined,
      title: '1. Information We Collect',
      points: [
        'Authorised Staff Profile: Name, work email address, phone number, role, and optional staff profile photo uploaded from Gallery or Camera.',
        'Student Enquiry & Admission Records: Applicant name, phone number, city, course interest, enquiry source, call outcomes, follow-up schedules, and counsellor notes.',
      ],
    ),
    _LegalSection(
      icon: Icons.phonelink_lock_outlined,
      title: '2. App Permissions & How They Are Used',
      points: [
        'Phone Calling (SIM): Requested only when you tap Phone Call to dial a student directly through your mobile SIM.',
        'Camera & Photo Gallery: Used only when you choose to upload or update your staff profile picture.',
        'Notifications: Used to deliver new student enquiry alerts and overdue callback reminders.',
      ],
    ),
    _LegalSection(
      icon: Icons.record_voice_over_outlined,
      title: '3. Calls, Transcripts & AI Assistance',
      points: [
        'Voice call logs, AI-assisted call summaries, transcripts, and notes are stored strictly for counselling continuity, admission guidance, and quality audit.',
        'Counsellors may access only the leads and call records authorised for their desk role.',
      ],
    ),
    _LegalSection(
      icon: Icons.shield_outlined,
      title: '4. Data Sharing & Security',
      points: [
        'Student and staff data is used solely for Xavier College of Hotel Management admissions operations and is never sold or shared with external advertisers.',
        'All sessions use bearer token authentication, validation checks, and institutional database access controls.',
      ],
    ),
    _LegalSection(
      icon: Icons.contact_support_outlined,
      title: '5. Retention & Contact',
      points: [
        'Profile photos can be updated or removed anytime from My Profile.',
        'For privacy queries or account/data removal requests, contact Xavier College of Hotel Management, Saheed Nagar, Bhubaneswar (www.xchm.in).',
      ],
    ),
  ];

  static const _termsSections = <_LegalSection>[
    _LegalSection(
      icon: Icons.verified_user_outlined,
      title: '1. Authorised Institutional Access',
      points: [
        'Xavier Counsellor is restricted to approved admissions counsellors and administrators of Xavier College of Hotel Management, Bhubaneswar.',
        'Each account requires administrator approval. Login credentials and access tokens must never be shared with unauthorised individuals.',
      ],
    ),
    _LegalSection(
      icon: Icons.support_agent_outlined,
      title: '2. Calling & Student Communication Standards',
      points: [
        'Counsellors must contact applicants respectfully and accurately communicate programme details, eligibility, fees, and campus schedules.',
        'Calling via device SIM or AI assistance must follow institutional guidelines and respect student consent preferences.',
      ],
    ),
    _LegalSection(
      icon: Icons.lock_outline_rounded,
      title: '3. Confidentiality of Applicant Data',
      points: [
        'Student phone numbers, transcripts, notes, and admission records are confidential college records.',
        'Exporting, screenshotting, forwarding, or using student data outside authorised admissions duties is strictly prohibited.',
      ],
    ),
    _LegalSection(
      icon: Icons.fact_check_outlined,
      title: '4. AI Summaries & Decision Responsibility',
      points: [
        'AI call notes, automatic language normalization, and priority indicators assist daily workflow but do not replace human verification before final enrolment.',
      ],
    ),
    _LegalSection(
      icon: Icons.gavel_outlined,
      title: '5. Access Revocation & Updates',
      points: [
        'College administrators may pause lead assignment, modify permissions, or revoke access at any time upon role change or breach of conduct.',
        'Continued use of the application implies acceptance of updated institutional Terms & Conditions.',
      ],
    ),
  ];

  @override
  void initState() {
    super.initState();
    activeTab = widget.initialTab;
  }

  @override
  Widget build(BuildContext context) {
    final isPrivacy = activeTab == LegalTab.privacy;
    final sections = isPrivacy ? _privacySections : _termsSections;
    final pageTitle = isPrivacy ? 'Privacy Policy' : 'Terms & Conditions';

    return Scaffold(
      backgroundColor: linen,
      appBar: AppBar(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.white,
        elevation: 0,
        leading: IconButton(
          tooltip: 'Back',
          icon: const Icon(Icons.arrow_back_rounded, color: midnight),
          onPressed: () => Navigator.of(context).pop(),
        ),
        title: Text(
          pageTitle,
          style: GoogleFonts.fraunces(color: midnight, fontWeight: FontWeight.w700, fontSize: 21),
        ),
        bottom: const PreferredSize(
          preferredSize: Size.fromHeight(1),
          child: Divider(height: 1, thickness: 1, color: hairline),
        ),
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 36),
        children: [
          Container(
            padding: const EdgeInsets.all(4),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: hairline),
            ),
            child: Row(
              children: [
                _TabPill(
                  key: const ValueKey('legal-tab-privacy'),
                  label: 'Privacy Policy',
                  active: isPrivacy,
                  onTap: () => setState(() => activeTab = LegalTab.privacy),
                ),
                _TabPill(
                  key: const ValueKey('legal-tab-terms'),
                  label: 'Terms & Conditions',
                  active: !isPrivacy,
                  onTap: () => setState(() => activeTab = LegalTab.terms),
                ),
              ],
            ),
          ),
          const SizedBox(height: 14),
          Container(
            padding: const EdgeInsets.all(18),
            decoration: BoxDecoration(
              gradient: const LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: [midnight, Color(0xFF103B2A)],
              ),
              borderRadius: BorderRadius.circular(22),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Container(
                      width: 38,
                      height: 38,
                      decoration: BoxDecoration(
                        color: honey.withValues(alpha: 0.16),
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: Icon(
                        isPrivacy ? Icons.privacy_tip_outlined : Icons.gavel_outlined,
                        color: honey,
                        size: 20,
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            pageTitle,
                            style: GoogleFonts.fraunces(color: Colors.white, fontSize: 19, fontWeight: FontWeight.w700),
                          ),
                          const Text(
                            'Xavier College of Hotel Management · Bhubaneswar',
                            style: TextStyle(color: Colors.white70, fontSize: 12, fontWeight: FontWeight.w500),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                Text(
                  isPrivacy
                      ? 'Explains how staff accounts, student enquiries, device permissions, and call logs are collected and protected.'
                      : 'Governs authorised staff access, applicant calling conduct, confidentiality, and usage of Xavier Counsellor.',
                  style: const TextStyle(color: Colors.white70, fontSize: 13, height: 1.45),
                ),
                const SizedBox(height: 10),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                  decoration: BoxDecoration(
                    color: Colors.white.withValues(alpha: 0.10),
                    borderRadius: BorderRadius.circular(999),
                  ),
                  child: const Text(
                    'Effective: December 2026 · Intake 2026-27',
                    style: TextStyle(color: honey, fontSize: 11, fontWeight: FontWeight.w700),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          for (final section in sections) ...[
            _LegalSectionCard(section: section),
            const SizedBox(height: 12),
          ],
          const SizedBox(height: 4),
          const Text(
            'Xavier College of Hotel Management · Saheed Nagar, Bhubaneswar · www.xchm.in',
            textAlign: TextAlign.center,
            style: TextStyle(color: muted, fontSize: 11.5, fontWeight: FontWeight.w600),
          ),
        ],
      ),
    );
  }
}

class _TabPill extends StatelessWidget {
  const _TabPill({
    super.key,
    required this.label,
    required this.active,
    required this.onTap,
  });

  final String label;
  final bool active;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: 10, horizontal: 8),
          decoration: BoxDecoration(
            color: active ? midnight : Colors.transparent,
            borderRadius: BorderRadius.circular(12),
          ),
          child: FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(
              label,
              maxLines: 1,
              style: TextStyle(
                color: active ? Colors.white : muted,
                fontSize: 13,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _LegalSectionCard extends StatelessWidget {
  const _LegalSectionCard({required this.section});

  final _LegalSection section;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: hairline),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 32,
                height: 32,
                decoration: BoxDecoration(
                  color: emeraldSoft,
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Icon(section.icon, size: 17, color: emerald),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  section.title,
                  style: const TextStyle(color: midnight, fontSize: 14.5, fontWeight: FontWeight.w800),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          for (var i = 0; i < section.points.length; i++) ...[
            if (i > 0) const SizedBox(height: 8),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Padding(
                  padding: EdgeInsets.only(top: 6, right: 8),
                  child: Icon(Icons.circle, size: 5, color: emerald),
                ),
                Expanded(
                  child: Text(
                    section.points[i],
                    style: const TextStyle(color: slateText, fontSize: 13, height: 1.5, fontWeight: FontWeight.w500),
                  ),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}
