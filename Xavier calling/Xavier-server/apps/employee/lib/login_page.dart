import 'dart:async';
import 'dart:ui';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import 'api.dart';
import 'legal_page.dart';
import 'notify.dart';
import 'shell.dart';
import 'theme.dart';
import 'toast.dart';
import 'widgets.dart';

const _navy = Color(0xFF071427);
const _gold = Color(0xFFE4C35A);
const _cream = Color(0xFFF5F7FB);
const _ink = Color(0xFF12203A);
const _muted = Color(0xFF6B7890);
const _line = Color(0xFFE4EBF4);
const _wideBreak = 860.0;

class LoginPage extends StatefulWidget {
  const LoginPage({super.key});

  @override
  State<LoginPage> createState() => _LoginPageState();
}

class _LoginPageState extends State<LoginPage> {
  final email = TextEditingController();
  final password = TextEditingController();
  bool remember = true;
  bool hidden = true;
  bool busy = false;
  String? error;
  Timer? _permTimer;

  @override
  void initState() {
    super.initState();
    _permTimer = Timer(const Duration(milliseconds: 500), () {
      if (mounted) NotificationService.I.requestPermission();
    });
  }

  Future<void> submit() async {
    setState(() {
      busy = true;
      error = null;
    });
    try {
      final data = await Api.I.post('/login', {'email': email.text.trim(), 'password': password.text});
      Api.I.token = data['token'] as String;
      final user = data['user'];
      if (user is Map) {
        if (user['name'] != null) {
          Api.I.userName = user['name'].toString().trim();
          Api.I.nameNotifier.value = Api.I.userName;
        }
        final rawAvatar = user['avatarUrl']?.toString().trim() ?? '';
        Api.I.avatarUrl = rawAvatar.isEmpty ? null : rawAvatar;
        Api.I.avatarNotifier.value = Api.I.avatarUrl;
      }
      await Api.I.save(remember: remember);
      if (!mounted) return;
      Navigator.pushReplacement(context, MaterialPageRoute(builder: (_) => const Shell()));
    } catch (e) {
      final text = e.toString().toLowerCase();
      final msg = text.contains('approve')
          ? 'Your account is waiting for an admin to approve it.'
          : text.contains('too many')
          ? 'Too many sign-in attempts. Wait 15 minutes.'
          : 'Invalid email or password. Please try again.';
      setState(() => error = msg);
      if (mounted) showAppToast(context, msg, error: true);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  void forgot() {
    showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
        title: const Text('Reset a password'),
        content: const Text(
          'This app does not send reset emails. Ask an admin on Team to set a new password for you.',
        ),
        actions: [TextButton(onPressed: () => Navigator.pop(context), child: const Text('OK'))],
      ),
    );
  }

  Future<void> _editServerHost() async {
    await showEditServerHostDialog(context);
  }

  @override
  void dispose() {
    _permTimer?.cancel();
    email.dispose();
    password.dispose();
    super.dispose();
  }

  InputDecoration _field({required String hint, required IconData icon, Widget? suffix}) {
    const border = OutlineInputBorder(
      borderRadius: BorderRadius.all(Radius.circular(12)),
      borderSide: BorderSide(color: _line),
    );
    return InputDecoration(
      hintText: hint,
      hintStyle: const TextStyle(color: Color(0xFF9AA7B8), fontWeight: FontWeight.w600, fontSize: 14),
      prefixIcon: Icon(icon, color: const Color(0xFF8FA0B3)),
      suffixIcon: suffix,
      filled: true,
      fillColor: const Color(0xFFF8FAFC),
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
      border: border,
      enabledBorder: border,
      focusedBorder: const OutlineInputBorder(
        borderRadius: BorderRadius.all(Radius.circular(12)),
        borderSide: BorderSide(color: _gold, width: 1.4),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final wide = MediaQuery.sizeOf(context).width >= _wideBreak;
    return Scaffold(
      backgroundColor: _cream,
      body: wide ? _wideLayout() : _phoneLayout(),
    );
  }

  Widget _wideLayout() {
    return Row(
      children: [
        const Expanded(flex: 12, child: _HeroPane()),
        SizedBox(
          width: 480,
          child: _FormPane(
            email: email,
            password: password,
            remember: remember,
            hidden: hidden,
            busy: busy,
            error: error,
            field: _field,
            onRemember: (value) => setState(() => remember = value),
            onToggleHidden: () => setState(() => hidden = !hidden),
            onForgot: forgot,
            onSubmit: busy ? null : submit,
          ),
        ),
      ],
    );
  }

  Widget _phoneLayout() {
    final size = MediaQuery.sizeOf(context);
    final small = size.height < 710;
    final inset = MediaQuery.paddingOf(context);
    final hero = (size.height * (small ? .24 : .31)).clamp(140.0, 268.0) + inset.top;
    final outerPad = size.width < 360 ? 12.0 : 18.0;
    final cardPad = size.width < 360 ? 18.0 : 22.0;
    const canvas = _cream;
    const emerald = Color(0xFF0A6234);
    const brass = Color(0xFF906422);
    const label = TextStyle(color: _ink, fontWeight: FontWeight.w700, fontSize: 12.5);
    InputDecoration input(String hint, IconData icon, [Widget? suffix]) {
      const edge = OutlineInputBorder(
        borderRadius: BorderRadius.all(Radius.circular(13)),
        borderSide: BorderSide(color: Color(0xFFDCE3ED)),
      );
      return InputDecoration(
        filled: true,
        fillColor: const Color(0xFFF8FAFD),
        hintText: hint,
        hintStyle: const TextStyle(fontSize: 13.5, color: Color(0xFF7B889B), fontWeight: FontWeight.w500),
        prefixIcon: Icon(icon, size: 19, color: const Color(0xFF6B7890)),
        suffixIcon: suffix,
        contentPadding: EdgeInsets.symmetric(vertical: small ? 12 : 14),
        enabledBorder: edge,
        border: edge,
        focusedBorder: edge.copyWith(
          borderSide: const BorderSide(color: emerald, width: 1.6),
        ),
      );
    }

    return ColoredBox(
      color: canvas,
      child: SingleChildScrollView(
        keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
        child: Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 520),
            child: AutofillGroup(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  SizedBox(
                    height: hero,
                    child: Stack(
                      fit: StackFit.expand,
                      children: [
                        Image.asset(
                          'assets/college-bg.jpg',
                          fit: BoxFit.cover,
                          alignment: const Alignment(0, .24),
                        ),
                        const DecoratedBox(
                          decoration: BoxDecoration(
                            gradient: LinearGradient(
                              begin: Alignment.topCenter,
                              end: Alignment.bottomCenter,
                              colors: [Color(0x55071427), Color(0x18071427), Color(0xA6071427)],
                              stops: [0, .5, 1],
                            ),
                          ),
                        ),
                        Positioned(
                          top: 0,
                          left: 0,
                          right: 0,
                          child: ClipRect(
                            child: BackdropFilter(
                              filter: ImageFilter.blur(sigmaX: 12, sigmaY: 12),
                              child: Container(
                                padding: EdgeInsets.fromLTRB(
                                  outerPad + 8,
                                  inset.top + (small ? 10 : 12),
                                  outerPad + 4,
                                  small ? 10 : 12,
                                ),
                                decoration: BoxDecoration(
                                  color: Colors.white.withValues(alpha: 0.97),
                                  border: const Border(bottom: BorderSide(color: Color(0xFFE2E8F0))),
                                  boxShadow: const [
                                    BoxShadow(
                                      color: Color(0x1407182F),
                                      blurRadius: 14,
                                      offset: Offset(0, 4),
                                    ),
                                  ],
                                ),
                                child: Row(
                                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                  crossAxisAlignment: CrossAxisAlignment.center,
                                  children: [
                                    Flexible(
                                      child: Align(
                                        alignment: Alignment.centerLeft,
                                        child: Image.asset(
                                          'assets/xchm_logo.png',
                                          height: small ? 38 : 48,
                                          fit: BoxFit.contain,
                                          filterQuality: FilterQuality.high,
                                          semanticLabel: 'Xavier College of Hotel Management',
                                        ),
                                      ),
                                    ),
                                    const SizedBox(width: 8),
                                    InkWell(
                                      borderRadius: BorderRadius.circular(999),
                                      onTap: _editServerHost,
                                      child: Container(
                                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                                        decoration: BoxDecoration(
                                          color: const Color(0xFFEDF6F3),
                                          borderRadius: BorderRadius.circular(999),
                                          border: Border.all(color: const Color(0xFFC5E0D6)),
                                        ),
                                        child: const Row(
                                          mainAxisSize: MainAxisSize.min,
                                          children: [
                                            Icon(Icons.verified_user_outlined, size: 13, color: emerald),
                                            SizedBox(width: 5),
                                            Text(
                                              'Staff App',
                                              style: TextStyle(
                                                fontSize: 11,
                                                fontWeight: FontWeight.w700,
                                                color: _ink,
                                              ),
                                            ),
                                          ],
                                        ),
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                          ),
                        ),
                        if (!small)
                          Positioned(
                            left: outerPad + 2,
                            right: outerPad + 2,
                            bottom: 24,
                            child: Align(
                              alignment: Alignment.centerLeft,
                              child: Container(
                                padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 6),
                                decoration: BoxDecoration(
                                  color: const Color(0xB8071427),
                                  borderRadius: BorderRadius.circular(999),
                                  border: Border.all(color: Colors.white.withValues(alpha: 0.24)),
                                ),
                                child: Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    Container(
                                      width: 7,
                                      height: 7,
                                      decoration: const BoxDecoration(
                                        color: Color(0xFF4ADE80),
                                        shape: BoxShape.circle,
                                      ),
                                    ),
                                    const SizedBox(width: 7),
                                    const Flexible(
                                      child: Text(
                                        'Bhubaneswar Campus · 24/7 Admissions',
                                        maxLines: 1,
                                        overflow: TextOverflow.ellipsis,
                                        style: TextStyle(
                                          color: Colors.white,
                                          fontSize: 11,
                                          fontWeight: FontWeight.w600,
                                        ),
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                          ),
                        const Positioned(
                          bottom: 0,
                          left: 0,
                          right: 0,
                          child: DecoratedBox(
                            decoration: BoxDecoration(
                              color: canvas,
                              borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
                            ),
                            child: SizedBox(height: 16),
                          ),
                        ),
                      ],
                    ),
                  ),
                  Padding(
                    padding: EdgeInsets.fromLTRB(outerPad, 0, outerPad, 14 + inset.bottom),
                    child: Container(
                      clipBehavior: Clip.antiAlias,
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(22),
                        border: Border.all(color: const Color(0xFFE1E8F0)),
                        boxShadow: const [
                          BoxShadow(
                            color: Color(0x1412203A),
                            blurRadius: 28,
                            offset: Offset(0, 12),
                          ),
                          BoxShadow(
                            color: Color(0x0A000000),
                            blurRadius: 8,
                            offset: Offset(0, 2),
                          ),
                        ],
                      ),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Container(
                            height: 3.5,
                            decoration: const BoxDecoration(
                              gradient: LinearGradient(
                                colors: [emerald, Color(0xFFD4A64A), _ink],
                              ),
                            ),
                          ),
                          Padding(
                            padding: EdgeInsets.fromLTRB(cardPad, small ? 14 : 20, cardPad, small ? 14 : 18),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.stretch,
                              children: [
                                Row(
                                  children: [
                                    Expanded(
                                      child: Align(
                                        alignment: Alignment.centerLeft,
                                        child: FittedBox(
                                          fit: BoxFit.scaleDown,
                                          alignment: Alignment.centerLeft,
                                          child: Container(
                                            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                                            decoration: BoxDecoration(
                                              color: const Color(0xFFEDF6F3),
                                              borderRadius: BorderRadius.circular(999),
                                              border: Border.all(color: const Color(0xFFCBE2D9)),
                                            ),
                                            child: const Row(
                                              mainAxisSize: MainAxisSize.min,
                                              children: [
                                                Icon(Icons.school_outlined, size: 13, color: emerald),
                                                SizedBox(width: 5),
                                                Text(
                                                  'Counsellor Portal',
                                                  style: TextStyle(
                                                    color: emerald,
                                                    letterSpacing: 0.7,
                                                    fontWeight: FontWeight.w800,
                                                    fontSize: 10.5,
                                                  ),
                                                ),
                                              ],
                                            ),
                                          ),
                                        ),
                                      ),
                                    ),
                                    const SizedBox(width: 8),
                                    const Text(
                                      'ADMISSIONS 2026–27',
                                      style: TextStyle(
                                        color: _muted,
                                        fontSize: 10.5,
                                        fontWeight: FontWeight.w700,
                                        letterSpacing: 0.5,
                                      ),
                                    ),
                                  ],
                                ),
                                SizedBox(height: small ? 8 : 12),
                                Text(
                                  'Welcome back',
                                  style: GoogleFonts.fraunces(
                                    color: _ink,
                                    fontSize: size.width < 360 ? 27 : 31,
                                    letterSpacing: -0.9,
                                    height: 1.1,
                                    fontWeight: FontWeight.w700,
                                  ),
                                ),
                                if (!small) ...[
                                  const SizedBox(height: 5),
                                  const Text(
                                    'Sign in to manage student leads, WhatsApp & AI calls.',
                                    style: TextStyle(color: _muted, fontSize: 12.5, height: 1.35),
                                  ),
                                ],
                                SizedBox(height: small ? 12 : 18),
                                const Text('Email address', style: label),
                                const SizedBox(height: 5),
                                TextField(
                                  controller: email,
                                  keyboardType: TextInputType.emailAddress,
                                  textInputAction: TextInputAction.next,
                                  autofillHints: const [AutofillHints.username],
                                  autocorrect: false,
                                  decoration: input('Enter your work email', Icons.mail_outline_rounded),
                                ),
                                SizedBox(height: small ? 8 : 12),
                                Row(
                                  children: [
                                    const Expanded(child: Text('Password', style: label)),
                                    TextButton(
                                      onPressed: forgot,
                                      style: TextButton.styleFrom(
                                        foregroundColor: brass,
                                        padding: EdgeInsets.zero,
                                        minimumSize: Size.zero,
                                        tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                                        textStyle: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12),
                                      ),
                                      child: const Text('Forgot password?'),
                                    ),
                                  ],
                                ),
                                const SizedBox(height: 5),
                                TextField(
                                  controller: password,
                                  obscureText: hidden,
                                  autofillHints: const [AutofillHints.password],
                                  autocorrect: false,
                                  enableSuggestions: false,
                                  textInputAction: TextInputAction.done,
                                  onSubmitted: (_) {
                                    if (!busy) submit();
                                  },
                                  decoration: input(
                                    'Enter your password',
                                    Icons.lock_outline_rounded,
                                    IconButton(
                                      tooltip: hidden ? 'Show password' : 'Hide password',
                                      onPressed: () => setState(() => hidden = !hidden),
                                      icon: Icon(
                                        hidden ? Icons.visibility_outlined : Icons.visibility_off_outlined,
                                        size: 20,
                                        color: _muted,
                                      ),
                                    ),
                                  ),
                                ),
                                Row(
                                  children: [
                                    Checkbox(
                                      activeColor: emerald,
                                      value: remember,
                                      visualDensity: VisualDensity.compact,
                                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(5)),
                                      onChanged: (v) => setState(() => remember = v ?? false),
                                    ),
                                    Expanded(
                                      child: InkWell(
                                        onTap: () => setState(() => remember = !remember),
                                        child: Padding(
                                          padding: EdgeInsets.symmetric(vertical: small ? 8 : 11),
                                          child: const Text(
                                            'Remember me',
                                            style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600, color: _ink),
                                          ),
                                        ),
                                      ),
                                    ),
                                  ],
                                ),
                                if (error != null)
                                  Container(
                                    margin: const EdgeInsets.only(bottom: 10),
                                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
                                    decoration: BoxDecoration(
                                      color: const Color(0xFFFEF2F2),
                                      borderRadius: BorderRadius.circular(11),
                                      border: Border.all(color: const Color(0xFFFECACA)),
                                    ),
                                    child: Text(
                                      error!,
                                      style: const TextStyle(color: danger, fontSize: 12.5, fontWeight: FontWeight.w600),
                                    ),
                                  ),
                                SizedBox(height: small ? 4 : 8),
                                DecoratedBox(
                                  decoration: BoxDecoration(
                                    gradient: const LinearGradient(
                                      colors: [_ink, Color(0xFF0A4D41)],
                                    ),
                                    borderRadius: BorderRadius.circular(14),
                                    boxShadow: const [
                                      BoxShadow(
                                        color: Color(0x3D12203A),
                                        blurRadius: 18,
                                        offset: Offset(0, 8),
                                      ),
                                    ],
                                  ),
                                  child: FilledButton(
                                    onPressed: busy ? null : submit,
                                    style: FilledButton.styleFrom(
                                      backgroundColor: Colors.transparent,
                                      shadowColor: Colors.transparent,
                                      minimumSize: Size.fromHeight(small ? 48 : 52),
                                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                                    ),
                                    child: busy
                                        ? const SizedBox.square(
                                            dimension: 20,
                                            child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                                          )
                                        : Row(
                                            mainAxisAlignment: MainAxisAlignment.center,
                                            children: [
                                              const Text(
                                                'Sign In',
                                                style: TextStyle(
                                                  fontSize: 15.5,
                                                  fontWeight: FontWeight.w700,
                                                  color: Colors.white,
                                                ),
                                              ),
                                              const SizedBox(width: 10),
                                              CircleAvatar(
                                                radius: 12,
                                                backgroundColor: _gold.withValues(alpha: 0.20),
                                                child: const Icon(Icons.arrow_forward_rounded, color: _gold, size: 15),
                                              ),
                                            ],
                                          ),
                                  ),
                                ),
                              ],
                            ),
                          ),
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 10),
                            decoration: const BoxDecoration(
                              color: Color(0xFFF6F9F8),
                              border: Border(top: BorderSide(color: Color(0xFFE7EEF2))),
                            ),
                            child: const Row(
                              children: [
                                Expanded(
                                  child: Text(
                                    'XAVIER / BHUBANESWAR',
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: TextStyle(
                                      color: _muted,
                                      fontSize: 10,
                                      letterSpacing: 1.2,
                                      fontWeight: FontWeight.w700,
                                    ),
                                  ),
                                ),
                                SizedBox(width: 8),
                                Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    Icon(Icons.lock_outline_rounded, size: 12, color: emerald),
                                    SizedBox(width: 4),
                                    Text(
                                      'xchm.in',
                                      style: TextStyle(
                                        color: emerald,
                                        fontSize: 10.5,
                                        fontWeight: FontWeight.w700,
                                      ),
                                    ),
                                  ],
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                  Padding(
                    padding: EdgeInsets.fromLTRB(outerPad, 6, outerPad, 22),
                    child: const _LegalLinksRow(),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _HeroPane extends StatelessWidget {
  const _HeroPane();

  @override
  Widget build(BuildContext context) {
    final display = GoogleFonts.fraunces(fontWeight: FontWeight.w700, color: Colors.white, height: 1.05);
    final content = Padding(
      padding: const EdgeInsets.fromLTRB(44, 36, 44, 28),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const _Brand(),
          const Spacer(),
          Text('Counsellor', style: display.copyWith(fontSize: 48)),
          Text('Portal', style: display.copyWith(fontSize: 48, color: _gold)),
          const SizedBox(height: 14),
          ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 420),
            child: Text(
              'Sign in to manage assigned leads, follow-ups and daily admission tasks.',
              style: GoogleFonts.plusJakartaSans(
                color: const Color(0xFFD7E0EE),
                fontSize: 16,
                height: 1.45,
                fontWeight: FontWeight.w500,
              ),
            ),
          ),
          const SizedBox(height: 22),
          const Wrap(
            spacing: 10,
            runSpacing: 10,
            children: [
              _HeroChip(icon: Icons.assignment_ind_outlined, label: 'Assigned leads'),
              _HeroChip(icon: Icons.event_repeat_rounded, label: 'Follow-ups'),
            ],
          ),
          const Spacer(),
          Text(
            'Building hospitality professionals for a brighter tomorrow.',
            style: GoogleFonts.fraunces(color: _gold, fontSize: 16, fontWeight: FontWeight.w600, height: 1.4),
          ),
        ],
      ),
    );

    final layers = <Widget>[
      const ColoredBox(color: _navy),
      const Opacity(
        opacity: 0.32,
        child: DecoratedBox(
          decoration: BoxDecoration(
            image: DecorationImage(
              image: AssetImage('assets/campus-hero.jpg'),
              fit: BoxFit.cover,
              alignment: Alignment(0, 0.2),
            ),
          ),
        ),
      ),
      const DecoratedBox(
        decoration: BoxDecoration(
          gradient: LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: [Color(0xCC102448), Color(0xF2071427)],
          ),
        ),
      ),
      const DecoratedBox(
        decoration: BoxDecoration(
          gradient: RadialGradient(
            center: Alignment(-0.9, -0.95),
            radius: 1.05,
            colors: [Color(0x2EE4C35A), Color(0x00071427)],
          ),
        ),
      ),
    ];

    return Stack(fit: StackFit.expand, children: [...layers, content]);
  }
}

class _Brand extends StatelessWidget {
  const _Brand();

  @override
  Widget build(BuildContext context) {
    final meta = GoogleFonts.plusJakartaSans(
      color: _gold,
      fontWeight: FontWeight.w700,
      letterSpacing: 1.8,
      fontSize: 11,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Image.asset(
          'assets/xchm_logo.png',
          height: 62,
          fit: BoxFit.contain,
          filterQuality: FilterQuality.high,
          semanticLabel: 'Xavier College of Hotel Management',
        ),
        const SizedBox(height: 10),
        Text('LEARN · SERVE · LEAD', style: meta),
      ],
    );
  }
}

class _HeroChip extends StatelessWidget {
  const _HeroChip({required this.icon, required this.label});

  final IconData icon;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
      decoration: BoxDecoration(
        color: Colors.white.withValues(alpha: 0.12),
        border: Border.all(color: Colors.white.withValues(alpha: 0.16)),
        borderRadius: BorderRadius.circular(999),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 16, color: _gold),
          const SizedBox(width: 8),
          Text(
            label,
            style: GoogleFonts.plusJakartaSans(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13),
          ),
        ],
      ),
    );
  }
}

class _FormPane extends StatelessWidget {
  const _FormPane({
    required this.email,
    required this.password,
    required this.remember,
    required this.hidden,
    required this.busy,
    required this.error,
    required this.field,
    required this.onRemember,
    required this.onToggleHidden,
    required this.onForgot,
    required this.onSubmit,
  });

  final TextEditingController email;
  final TextEditingController password;
  final bool remember;
  final bool hidden;
  final bool busy;
  final String? error;
  final InputDecoration Function({required String hint, required IconData icon, Widget? suffix}) field;
  final ValueChanged<bool> onRemember;
  final VoidCallback onToggleHidden;
  final VoidCallback onForgot;
  final VoidCallback? onSubmit;

  @override
  Widget build(BuildContext context) {
    return ColoredBox(
      color: _cream,
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(22, 22, 22, 16),
          child: Column(
            children: [
              Expanded(
                child: Center(
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(maxWidth: 420),
                    child: Container(
                      width: double.infinity,
                      padding: const EdgeInsets.fromLTRB(26, 28, 26, 24),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(24),
                        boxShadow: const [
                          BoxShadow(color: Color(0x330F172A), blurRadius: 40, offset: Offset(0, 18)),
                        ],
                      ),
                      child: SingleChildScrollView(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Welcome back',
                              style: GoogleFonts.fraunces(fontSize: 28, fontWeight: FontWeight.w700, color: _ink),
                            ),
                            const SizedBox(height: 6),
                            const Text(
                              'Sign in to Xavier Counsellor Portal',
                              style: TextStyle(color: _muted, fontSize: 14, fontWeight: FontWeight.w600),
                            ),
                            const SizedBox(height: 22),
                            const Text(
                              'EMAIL ADDRESS',
                              style: TextStyle(
                                color: _muted,
                                fontSize: 12,
                                fontWeight: FontWeight.w800,
                                letterSpacing: 0.4,
                              ),
                            ),
                            const SizedBox(height: 6),
                            TextField(
                              controller: email,
                              keyboardType: TextInputType.emailAddress,
                              textInputAction: TextInputAction.next,
                              decoration: field(hint: 'Email address', icon: Icons.mail_outline_rounded),
                            ),
                            const SizedBox(height: 14),
                            const Text(
                              'PASSWORD',
                              style: TextStyle(
                                color: _muted,
                                fontSize: 12,
                                fontWeight: FontWeight.w800,
                                letterSpacing: 0.4,
                              ),
                            ),
                            const SizedBox(height: 6),
                            TextField(
                              controller: password,
                              obscureText: hidden,
                              onSubmitted: (_) => onSubmit?.call(),
                              decoration: field(
                                hint: 'Password',
                                icon: Icons.lock_outline_rounded,
                                suffix: IconButton(
                                  onPressed: onToggleHidden,
                                  icon: Icon(
                                    hidden ? Icons.visibility_outlined : Icons.visibility_off_outlined,
                                    color: const Color(0xFF8FA0B3),
                                  ),
                                ),
                              ),
                            ),
                            const SizedBox(height: 10),
                            Row(
                              children: [
                                SizedBox(
                                  width: 22,
                                  height: 22,
                                  child: Checkbox(
                                    value: remember,
                                    activeColor: _navy,
                                    checkColor: Colors.white,
                                    materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                                    visualDensity: VisualDensity.compact,
                                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(5)),
                                    onChanged: (value) => onRemember(value ?? true),
                                  ),
                                ),
                                const SizedBox(width: 8),
                                const Expanded(
                                  child: Text(
                                    'Remember me',
                                    style: TextStyle(fontWeight: FontWeight.w600, fontSize: 13, color: _ink),
                                  ),
                                ),
                                TextButton(
                                  onPressed: onForgot,
                                  style: TextButton.styleFrom(
                                    visualDensity: VisualDensity.compact,
                                    foregroundColor: _navy,
                                  ),
                                  child: const Text(
                                    'Forgot password?',
                                    style: TextStyle(fontWeight: FontWeight.w800, fontSize: 13, color: _navy),
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 14),
                            _SignInButton(busy: busy, onPressed: onSubmit),
                            if (error != null) ...[
                              const SizedBox(height: 12),
                              Container(
                                width: double.infinity,
                                padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
                                decoration: BoxDecoration(
                                  color: const Color(0xFFFFE5E5),
                                  borderRadius: BorderRadius.circular(12),
                                ),
                                child: Row(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    const Icon(Icons.error_rounded, color: danger, size: 20),
                                    const SizedBox(width: 8),
                                    Expanded(
                                      child: Text(
                                        error!,
                                        style: const TextStyle(
                                          color: danger,
                                          fontWeight: FontWeight.w700,
                                          height: 1.35,
                                          fontSize: 13.5,
                                        ),
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ],
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
              ),
              const SizedBox(height: 12),
              const _LegalLinksRow(),
              const SizedBox(height: 6),
              Text(
                '© 2026 Xavier Hotel Management, Bhubaneswar',
                textAlign: TextAlign.center,
                style: GoogleFonts.plusJakartaSans(color: _muted, fontSize: 11, fontWeight: FontWeight.w600),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _SignInButton extends StatelessWidget {
  const _SignInButton({required this.busy, required this.onPressed});

  final bool busy;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: double.infinity,
      height: 52,
      child: FilledButton(
        onPressed: onPressed,
        style: FilledButton.styleFrom(
          backgroundColor: _gold,
          foregroundColor: _navy,
          disabledBackgroundColor: _gold.withValues(alpha: 0.7),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        ),
        child: busy
            ? const SizedBox(
                width: 22,
                height: 22,
                child: CircularProgressIndicator(strokeWidth: 2.4, color: _navy),
              )
            : Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Text(
                    'Sign In',
                    style: GoogleFonts.plusJakartaSans(fontWeight: FontWeight.w800, fontSize: 16, color: _navy),
                  ),
                  const SizedBox(width: 8),
                  const Icon(Icons.arrow_forward_rounded, size: 18, color: _navy),
                ],
              ),
      ),
    );
  }
}

class _LegalLinksRow extends StatelessWidget {
  const _LegalLinksRow();

  void _open(BuildContext context, LegalTab tab) {
    Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => LegalPage(initialTab: tab)),
    );
  }

  @override
  Widget build(BuildContext context) {
    const linkColor = Color(0xFF0A6234);
    return Wrap(
      alignment: WrapAlignment.center,
      crossAxisAlignment: WrapCrossAlignment.center,
      spacing: 4,
      runSpacing: 2,
      children: [
        const Text(
          'By signing in, you agree to our',
          style: TextStyle(color: _muted, fontSize: 11, fontWeight: FontWeight.w500),
        ),
        InkWell(
          onTap: () => _open(context, LegalTab.terms),
          borderRadius: BorderRadius.circular(4),
          child: const Padding(
            padding: EdgeInsets.symmetric(horizontal: 2, vertical: 2),
            child: Text(
              'Terms & Conditions',
              style: TextStyle(
                color: linkColor,
                fontSize: 11,
                fontWeight: FontWeight.w700,
                decoration: TextDecoration.underline,
                decorationColor: linkColor,
              ),
            ),
          ),
        ),
        const Text('·', style: TextStyle(color: _muted, fontSize: 11, fontWeight: FontWeight.w700)),
        InkWell(
          onTap: () => _open(context, LegalTab.privacy),
          borderRadius: BorderRadius.circular(4),
          child: const Padding(
            padding: EdgeInsets.symmetric(horizontal: 2, vertical: 2),
            child: Text(
              'Privacy Policy',
              style: TextStyle(
                color: linkColor,
                fontSize: 11,
                fontWeight: FontWeight.w700,
                decoration: TextDecoration.underline,
                decorationColor: linkColor,
              ),
            ),
          ),
        ),
      ],
    );
  }
}
