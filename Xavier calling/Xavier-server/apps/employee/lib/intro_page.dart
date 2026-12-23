import 'dart:async';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import 'api.dart';
import 'login_page.dart';
import 'shell.dart';

class IntroSplashScreen extends StatefulWidget {
  const IntroSplashScreen({
    super.key,
    this.duration = const Duration(seconds: 3),
    this.nextBuilder,
  });

  final Duration duration;
  final WidgetBuilder? nextBuilder;

  @override
  State<IntroSplashScreen> createState() => _IntroSplashScreenState();
}

class _IntroSplashScreenState extends State<IntroSplashScreen> with SingleTickerProviderStateMixin {
  late final AnimationController _master;
  Timer? _navTimer;
  bool _navigated = false;

  static const _ivoryTop = Color(0xFFFCFBF8);
  static const _ivoryBottom = Color(0xFFF3F6FA);
  static const _navy = Color(0xFF12203A);
  static const _emerald = Color(0xFF0A6234);
  static const _bronze = Color(0xFF8C6B2F);
  static const _slate = Color(0xFF5A677A);
  static const _line = Color(0xFFE3E8F0);

  @override
  void initState() {
    super.initState();
    _master = AnimationController(vsync: this, duration: widget.duration)..forward();
    _navTimer = Timer(widget.duration, _goNext);
  }

  @override
  void dispose() {
    _navTimer?.cancel();
    _master.dispose();
    super.dispose();
  }

  Future<void> _goNext() async {
    if (!mounted || _navigated) return;
    _navigated = true;
    _navTimer?.cancel();

    if (widget.nextBuilder == null && Api.I.token != null) {
      try {
        await Api.I.get('/me').timeout(const Duration(seconds: 2));
      } catch (_) {
        // UnauthorizedException clears Api.I.token automatically; network errors keep saved session offline.
      }
      if (!mounted) return;
    }

    final target = widget.nextBuilder ?? (_) => (Api.I.token == null ? const LoginPage() : const Shell());
    Navigator.of(context).pushReplacement(
      PageRouteBuilder<void>(
        transitionDuration: const Duration(milliseconds: 550),
        pageBuilder: (ctx, animation, secondaryAnimation) => target(ctx),
        transitionsBuilder: (_, animation, secondaryAnimation, child) {
          final fade = CurvedAnimation(parent: animation, curve: Curves.easeOutCubic);
          return FadeTransition(opacity: fade, child: child);
        },
      ),
    );
  }

  double _seg(double start, double end) {
    final t = _master.value;
    if (t <= start) return 0;
    if (t >= end) return 1;
    return Curves.easeOutCubic.transform((t - start) / (end - start));
  }

  String _statusLabel(double t) {
    if (t < 0.42) return 'Preparing Admissions Desk';
    if (t < 0.82) return 'Syncing Bhubaneswar Campus';
    return 'Ready';
  }

  @override
  Widget build(BuildContext context) {
    final size = MediaQuery.sizeOf(context);
    final compact = size.width < 380 || size.height < 680;

    return Scaffold(
      backgroundColor: _ivoryTop,
      body: AnimatedBuilder(
        animation: _master,
        builder: (context, _) {
          final t = _master.value;
          final frameT = _seg(0.0, 0.24);
          final logoT = _seg(0.04, 0.28);
          final ruleT = _seg(0.16, 0.36);
          final kickerT = _seg(0.22, 0.40);
          final titleT = _seg(0.28, 0.48);
          final cardT = _seg(0.40, 0.60);
          final col1 = _seg(0.44, 0.62);
          final col2 = _seg(0.52, 0.70);
          final col3 = _seg(0.60, 0.78);
          final exitFade = t > 0.92 ? (1.0 - ((t - 0.92) / 0.08)).clamp(0.0, 1.0) : 1.0;

          return Opacity(
            opacity: exitFade,
            child: Stack(
              fit: StackFit.expand,
              children: [
                // Architectural ivory silk canvas + whisper-clean ambient framing
                DecoratedBox(
                  decoration: const BoxDecoration(
                    gradient: LinearGradient(
                      begin: Alignment.topCenter,
                      end: Alignment.bottomCenter,
                      colors: [_ivoryTop, _ivoryBottom],
                    ),
                  ),
                  child: CustomPaint(
                    painter: _ExecutiveBackdropPainter(reveal: frameT),
                  ),
                ),

                // Main centered editorial composition
                SafeArea(
                  child: Padding(
                    padding: EdgeInsets.symmetric(horizontal: compact ? 20 : 28),
                    child: Column(
                      children: [
                        // Minimal top masthead + quiet Skip control aligned on the right
                        Padding(
                          padding: EdgeInsets.only(top: compact ? 20 : 24),
                          child: Row(
                            mainAxisAlignment: MainAxisAlignment.end,
                            children: [
                              Flexible(
                                child: Opacity(
                                  opacity: kickerT,
                                  child: Text(
                                    'ESTD. 2006  ·  BHUBANESWAR',
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: GoogleFonts.plusJakartaSans(
                                      color: _bronze,
                                      fontSize: compact ? 9 : 10,
                                      fontWeight: FontWeight.w700,
                                      letterSpacing: 1.4,
                                    ),
                                  ),
                                ),
                              ),
                              const SizedBox(width: 10),
                              TextButton(
                                onPressed: _goNext,
                                style: TextButton.styleFrom(
                                  foregroundColor: _navy,
                                  backgroundColor: Colors.white.withValues(alpha: 0.88),
                                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
                                  minimumSize: Size.zero,
                                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                                  shape: RoundedRectangleBorder(
                                    borderRadius: BorderRadius.circular(999),
                                    side: const BorderSide(color: _line),
                                  ),
                                ),
                                child: Text(
                                  'Skip →',
                                  style: GoogleFonts.plusJakartaSans(
                                    fontSize: 12,
                                    fontWeight: FontWeight.w600,
                                    color: _navy,
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),

                        const Spacer(flex: 3),

                        ConstrainedBox(
                          constraints: const BoxConstraints(maxWidth: 400),
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              // Transparent official XCHM logo directly on silk ivory (zero card/box/rings)
                              Transform.translate(
                                offset: Offset(0, 14 * (1 - logoT)),
                                child: Opacity(
                                  opacity: logoT,
                                  child: Image.asset(
                                    'assets/xchm_logo.png',
                                    height: compact ? 64 : 78,
                                    fit: BoxFit.contain,
                                    filterQuality: FilterQuality.high,
                                    semanticLabel: 'Xavier College of Hotel Management',
                                  ),
                                ),
                              ),

                              SizedBox(height: compact ? 18 : 24),

                              // Measured hairline gold-emerald divider
                              Container(
                                width: 64 * ruleT,
                                height: 2,
                                decoration: BoxDecoration(
                                  borderRadius: BorderRadius.circular(2),
                                  gradient: const LinearGradient(
                                    colors: [_emerald, Color(0xFFD4A64A)],
                                  ),
                                ),
                              ),

                              SizedBox(height: compact ? 16 : 22),

                              // Institutional kicker
                              Transform.translate(
                                offset: Offset(0, 10 * (1 - kickerT)),
                                child: Opacity(
                                  opacity: kickerT,
                                  child: Text(
                                    'XAVIER COLLEGE OF HOTEL MANAGEMENT',
                                    textAlign: TextAlign.center,
                                    style: GoogleFonts.plusJakartaSans(
                                      color: _emerald,
                                      fontSize: compact ? 9.5 : 10.5,
                                      fontWeight: FontWeight.w800,
                                      letterSpacing: 2.1,
                                    ),
                                  ),
                                ),
                              ),

                              const SizedBox(height: 8),

                              // Authoritative Fraunces editorial title & subtitle
                              Transform.translate(
                                offset: Offset(0, 14 * (1 - titleT)),
                                child: Opacity(
                                  opacity: titleT,
                                  child: Column(
                                    children: [
                                      Text(
                                        'Admissions Desk',
                                        textAlign: TextAlign.center,
                                        style: GoogleFonts.fraunces(
                                          color: _navy,
                                          fontSize: compact ? 28 : 34,
                                          height: 1.08,
                                          fontWeight: FontWeight.w700,
                                          letterSpacing: -0.7,
                                        ),
                                      ),
                                      const SizedBox(height: 10),
                                      Text(
                                        'Unified workspace for student counselling,\nvoice intelligence & campus visits.',
                                        textAlign: TextAlign.center,
                                        style: GoogleFonts.plusJakartaSans(
                                          color: _slate,
                                          fontSize: compact ? 12.5 : 13.5,
                                          height: 1.48,
                                          fontWeight: FontWeight.w500,
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                              ),

                              SizedBox(height: compact ? 22 : 30),

                              // Clean architectural 3-pillar summary bar
                              Transform.translate(
                                offset: Offset(0, 14 * (1 - cardT)),
                                child: Opacity(
                                  opacity: cardT,
                                  child: Container(
                                    padding: EdgeInsets.symmetric(
                                      vertical: compact ? 12 : 15,
                                      horizontal: compact ? 8 : 12,
                                    ),
                                    decoration: BoxDecoration(
                                      color: Colors.white.withValues(alpha: 0.92),
                                      borderRadius: BorderRadius.circular(16),
                                      border: Border.all(color: _line),
                                      boxShadow: const [
                                        BoxShadow(
                                          color: Color(0x0D12203A),
                                          blurRadius: 24,
                                          offset: Offset(0, 10),
                                        ),
                                      ],
                                    ),
                                    child: IntrinsicHeight(
                                      child: Row(
                                        children: [
                                          Expanded(
                                            child: _PillarCell(
                                              progress: col1,
                                              icon: Icons.call_outlined,
                                              accent: _emerald,
                                              title: '24/7 AI',
                                              subtitle: 'Voice Desk',
                                            ),
                                          ),
                                          const VerticalDivider(width: 1, thickness: 1, color: _line),
                                          Expanded(
                                            child: _PillarCell(
                                              progress: col2,
                                              icon: Icons.chat_bubble_outline_rounded,
                                              accent: _navy,
                                              title: 'Instant',
                                              subtitle: 'WhatsApp',
                                            ),
                                          ),
                                          const VerticalDivider(width: 1, thickness: 1, color: _line),
                                          Expanded(
                                            child: _PillarCell(
                                              progress: col3,
                                              icon: Icons.school_outlined,
                                              accent: _bronze,
                                              title: 'Live',
                                              subtitle: 'Lead CRM',
                                            ),
                                          ),
                                        ],
                                      ),
                                    ),
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),

                        const Spacer(flex: 3),

                        // Quiet minimalist bottom progress rail & domain signature
                        Padding(
                          padding: EdgeInsets.only(bottom: compact ? 16 : 24),
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Text(
                                _statusLabel(t),
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: GoogleFonts.plusJakartaSans(
                                  color: _slate,
                                  fontSize: 11.5,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                              const SizedBox(height: 10),
                              SizedBox(
                                width: 132,
                                child: ClipRRect(
                                  borderRadius: BorderRadius.circular(999),
                                  child: Container(
                                    height: 2.5,
                                    color: _line,
                                    alignment: Alignment.centerLeft,
                                    child: FractionallySizedBox(
                                      widthFactor: t.clamp(0.04, 1.0),
                                      child: Container(
                                        decoration: const BoxDecoration(
                                          gradient: LinearGradient(
                                            colors: [_emerald, _navy],
                                          ),
                                        ),
                                      ),
                                    ),
                                  ),
                                ),
                              ),
                              const SizedBox(height: 14),
                              Text(
                                'WWW.XCHM.IN',
                                style: GoogleFonts.plusJakartaSans(
                                  color: const Color(0xFF94A0B2),
                                  fontSize: 9.5,
                                  fontWeight: FontWeight.w700,
                                  letterSpacing: 2.2,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _PillarCell extends StatelessWidget {
  const _PillarCell({
    required this.progress,
    required this.icon,
    required this.accent,
    required this.title,
    required this.subtitle,
  });

  final double progress;
  final IconData icon;
  final Color accent;
  final String title;
  final String subtitle;

  @override
  Widget build(BuildContext context) {
    return Transform.translate(
      offset: Offset(0, 8 * (1 - progress)),
      child: Opacity(
        opacity: progress,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 2),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(icon, size: 17, color: accent),
              const SizedBox(height: 6),
              Text(
                title,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: GoogleFonts.plusJakartaSans(
                  color: const Color(0xFF12203A),
                  fontSize: 12.5,
                  fontWeight: FontWeight.w800,
                  letterSpacing: -0.2,
                ),
              ),
              const SizedBox(height: 2),
              Text(
                subtitle,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: GoogleFonts.plusJakartaSans(
                  color: const Color(0xFF6B7890),
                  fontSize: 10.5,
                  fontWeight: FontWeight.w500,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _ExecutiveBackdropPainter extends CustomPainter {
  _ExecutiveBackdropPainter({required this.reveal});

  final double reveal;

  @override
  void paint(Canvas canvas, Size size) {
    // Whisper-soft ambient bronze & emerald corner light washes
    final topGlow = Offset(size.width * 0.84, size.height * 0.14);
    final bottomGlow = Offset(size.width * 0.16, size.height * 0.86);

    canvas.drawCircle(
      topGlow,
      size.width * 0.52,
      Paint()
        ..shader = RadialGradient(
          colors: [
            const Color(0xFFD4A64A).withValues(alpha: 0.08),
            Colors.transparent,
          ],
        ).createShader(Rect.fromCircle(center: topGlow, radius: size.width * 0.52)),
    );

    canvas.drawCircle(
      bottomGlow,
      size.width * 0.48,
      Paint()
        ..shader = RadialGradient(
          colors: [
            const Color(0xFF0A6234).withValues(alpha: 0.06),
            Colors.transparent,
          ],
        ).createShader(Rect.fromCircle(center: bottomGlow, radius: size.width * 0.48)),
    );

    // Architectural inset hairline frame (quiet luxury stationery detail)
    const inset = 14.0;
    final frameRect = Rect.fromLTWH(inset, inset, size.width - inset * 2, size.height - inset * 2);
    final linePaint = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 0.8
      ..color = const Color(0xFF12203A).withValues(alpha: 0.065 * reveal);
    canvas.drawRRect(RRect.fromRectAndRadius(frameRect, const Radius.circular(20)), linePaint);
  }

  @override
  bool shouldRepaint(covariant _ExecutiveBackdropPainter oldDelegate) => oldDelegate.reveal != reveal;
}
