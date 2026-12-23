import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import 'api.dart';
import 'format.dart';
import 'theme.dart';
import 'toast.dart';
import 'widgets.dart';

class AddFollowUpPage extends StatefulWidget {
  const AddFollowUpPage({super.key, required this.leadId, required this.name, this.status = 'OPEN', this.phone = ''});
  final String leadId;
  final String name;
  final String status;
  final String phone;

  @override
  State<AddFollowUpPage> createState() => _AddFollowUpPageState();
}

class _AddFollowUpPageState extends State<AddFollowUpPage> {
  final reason = TextEditingController();
  bool busy = false;
  String? error;

  static const _emerald = Color(0xFF0A6234);

  @override
  void dispose() {
    reason.dispose();
    super.dispose();
  }

  Future<void> save() async {
    final text = reason.text.trim();
    if (text.isEmpty) {
      setState(() => error = 'Write a reason for the follow-up.');
      showAppToast(context, 'Write a reason for the follow-up.', error: true);
      return;
    }
    setState(() {
      busy = true;
      error = null;
    });
    try {
      await Api.I.post('/leads/${widget.leadId}/follow-ups', {
        'reason': text,
        'dueAt': DateTime.now().add(const Duration(days: 1)).toIso8601String(),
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
      appBar: AppBar(title: const Text('Add Follow-up')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
        children: [
          Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(18),
              border: Border.all(color: const Color(0xFFE3E9F0)),
              boxShadow: const [
                BoxShadow(color: Color(0x0A12203A), blurRadius: 14, offset: Offset(0, 4)),
              ],
            ),
            child: Row(
              children: [
                InitialAvatar(name: widget.name),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        widget.name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: GoogleFonts.fraunces(fontWeight: FontWeight.w700, fontSize: 17, color: midnight),
                      ),
                      if (widget.phone.isNotEmpty)
                        Text(prettyPhone(widget.phone), style: const TextStyle(color: muted, fontSize: 13)),
                    ],
                  ),
                ),
                StatusBadge(text: badgeText({'status': widget.status, 'hot': false})),
              ],
            ),
          ),
          const SizedBox(height: 14),
          Container(
            padding: const EdgeInsets.all(18),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(20),
              border: Border.all(color: const Color(0xFFE3E9F0)),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Text('Callback reason', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: midnight)),
                const SizedBox(height: 8),
                TextField(
                  controller: reason,
                  maxLength: 200,
                  maxLines: 4,
                  decoration: const InputDecoration(
                    hintText: 'e.g. Share fee details, call father, campus visit',
                    fillColor: Color(0xFFF8FAFD),
                  ),
                ),
                const SizedBox(height: 8),
                Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: const Color(0xFFEDF6F3),
                    borderRadius: BorderRadius.circular(13),
                    border: Border.all(color: const Color(0xFFCBE2D9)),
                  ),
                  child: const Row(
                    children: [
                      Icon(Icons.schedule_rounded, color: _emerald, size: 18),
                      SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          'Due time will be set to tomorrow automatically.',
                          style: TextStyle(color: _emerald, fontWeight: FontWeight.w600, fontSize: 12.5),
                        ),
                      ),
                    ],
                  ),
                ),
                if (error != null) ...[const SizedBox(height: 12), ErrorBox(text: error!)],
                const SizedBox(height: 16),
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
                      busy ? 'Saving…' : 'Save Follow-up',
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
