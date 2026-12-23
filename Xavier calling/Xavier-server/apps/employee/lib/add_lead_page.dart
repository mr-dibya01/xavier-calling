import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:google_fonts/google_fonts.dart';

import 'api.dart';
import 'theme.dart';
import 'toast.dart';
import 'widgets.dart';

const fallbackCourses = ['Bachelor of Hotel Management', 'Diploma in Hotel Management'];

class AddLeadPage extends StatefulWidget {
  const AddLeadPage({super.key});

  @override
  State<AddLeadPage> createState() => _AddLeadPageState();
}

class _AddLeadPageState extends State<AddLeadPage> {
  final name = TextEditingController();
  final phone = TextEditingController();
  final city = TextEditingController();
  List<String> courses = fallbackCourses;
  String course = fallbackCourses.first;
  bool consent = true;
  bool busy = false;
  String? error;

  static const _emerald = Color(0xFF0A6234);

  @override
  void initState() {
    super.initState();
    loadCourses();
  }

  Future<void> loadCourses() async {
    try {
      final data = await Api.I.get('/courses');
      final names = (data['courses'] as List).map((item) => item.toString()).where((item) => item.isNotEmpty).toList();
      if (!mounted || names.isEmpty) return;
      setState(() {
        courses = names;
        course = names.first;
      });
    } catch (_) {}
  }

  @override
  void dispose() {
    name.dispose();
    phone.dispose();
    city.dispose();
    super.dispose();
  }

  String digits() => phone.text.replaceAll(RegExp(r'\D'), '');

  Future<void> save() async {
    final mobile = digits();
    final local = mobile.length == 12 && mobile.startsWith('91') ? mobile.substring(2) : mobile;
    if (name.text.trim().isEmpty) {
      setState(() => error = 'Enter the student name.');
      showAppToast(context, 'Enter the student name.', error: true);
      return;
    }
    if (local.length != 10) {
      setState(() => error = 'Enter 10 digit mobile number.');
      showAppToast(context, 'Enter 10 digit mobile number.', error: true);
      return;
    }
    setState(() {
      busy = true;
      error = null;
    });
    try {
      await Api.I.post('/leads', {
        'name': name.text.trim(),
        'phone': local,
        'city': city.text.trim(),
        'course': course,
        'consent': consent,
      });
      if (!mounted) return;
      Navigator.pop(context, true);
    } catch (e) {
      if (!mounted) return;
      showAppToast(context, e.toString(), error: true);
      setState(() => error = e.toString());
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Add New Lead')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
        children: [
          Container(
            padding: const EdgeInsets.all(18),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(22),
              border: Border.all(color: const Color(0xFFE3E9F0)),
              boxShadow: const [
                BoxShadow(color: Color(0x0D12203A), blurRadius: 20, offset: Offset(0, 8)),
              ],
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Text(
                  'WALK-IN & MANUAL INTAKE',
                  style: TextStyle(
                    color: Color(0xFF906422),
                    fontSize: 10,
                    fontWeight: FontWeight.w800,
                    letterSpacing: 1.3,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  'Student enquiry',
                  style: GoogleFonts.fraunces(fontSize: 24, fontWeight: FontWeight.w700, color: midnight),
                ),
                const SizedBox(height: 16),
                const _Label('Full Name'),
                TextField(
                  controller: name,
                  textCapitalization: TextCapitalization.words,
                  decoration: const InputDecoration(
                    hintText: 'Enter student name',
                    prefixIcon: Icon(Icons.person_outline_rounded, size: 20, color: muted),
                    fillColor: Color(0xFFF8FAFD),
                  ),
                ),
                const SizedBox(height: 14),
                const _Label('Phone Number'),
                TextField(
                  controller: phone,
                  keyboardType: TextInputType.phone,
                  inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9+]'))],
                  decoration: const InputDecoration(
                    hintText: 'Enter 10 digit mobile number',
                    prefixIcon: Icon(Icons.phone_outlined, size: 20, color: muted),
                    fillColor: Color(0xFFF8FAFD),
                  ),
                ),
                const SizedBox(height: 14),
                const _Label('City'),
                TextField(
                  controller: city,
                  textCapitalization: TextCapitalization.words,
                  decoration: const InputDecoration(
                    hintText: 'Enter city name',
                    prefixIcon: Icon(Icons.location_on_outlined, size: 20, color: muted),
                    fillColor: Color(0xFFF8FAFD),
                  ),
                ),
                const SizedBox(height: 14),
                const _Label('Course'),
                DropdownButtonFormField<String>(
                  key: ValueKey(courses.join('|')),
                  initialValue: course,
                  decoration: const InputDecoration(
                    prefixIcon: Icon(Icons.school_outlined, size: 20, color: _emerald),
                    fillColor: Color(0xFFF8FAFD),
                  ),
                  items: courses.map((item) => DropdownMenuItem(value: item, child: Text(item))).toList(),
                  onChanged: (value) {
                    if (value != null) setState(() => course = value);
                  },
                ),
                const SizedBox(height: 14),
                Container(
                  decoration: BoxDecoration(
                    color: consent ? const Color(0xFFEDF6F3) : const Color(0xFFF8FAFD),
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(
                      color: consent ? const Color(0xFFCBE2D9) : const Color(0xFFE3E9F0),
                    ),
                  ),
                  child: CheckboxListTile(
                    contentPadding: const EdgeInsets.symmetric(horizontal: 8),
                    controlAffinity: ListTileControlAffinity.leading,
                    value: consent,
                    activeColor: _emerald,
                    onChanged: (value) => setState(() => consent = value ?? false),
                    title: const Text(
                      'Student gave consent to call',
                      style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w600, color: midnight),
                    ),
                  ),
                ),
                if (error != null) ...[const SizedBox(height: 12), ErrorBox(text: error!)],
                const SizedBox(height: 18),
                DecoratedBox(
                  decoration: BoxDecoration(
                    gradient: const LinearGradient(colors: [midnight, Color(0xFF0A4D41)]),
                    borderRadius: BorderRadius.circular(14),
                    boxShadow: const [
                      BoxShadow(color: Color(0x3312203A), blurRadius: 14, offset: Offset(0, 6)),
                    ],
                  ),
                  child: FilledButton(
                    onPressed: busy ? null : save,
                    style: FilledButton.styleFrom(
                      backgroundColor: Colors.transparent,
                      shadowColor: Colors.transparent,
                      minimumSize: const Size.fromHeight(50),
                    ),
                    child: Text(
                      busy ? 'Saving…' : 'Save Lead',
                      style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 15.5),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _Label extends StatelessWidget {
  const _Label(this.text);
  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Text(text, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12.5, color: midnight)),
    );
  }
}
