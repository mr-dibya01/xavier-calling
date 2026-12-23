import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

const blue = Color(0xFF2563EB);
const ink = Color(0xFF1C2430);
const muted = Color(0xFF64748B);
const paper = Color(0xFFF4F7FB);
const line = Color(0xFFE6EAF0);
const danger = Color(0xFFE11D48);
const callGreen = Color(0xFF10B981);

const midnight = Color(0xFF0E1B2E);
const emerald = Color(0xFF0A6234);
const emeraldSoft = Color(0xFFEDF7F2);
const honey = Color(0xFFF3D187);
const gold = Color(0xFFD4A64A);
const bronze = Color(0xFF906422);
const linen = Color(0xFFF3F5F8);
const hairline = Color(0xFFE7ECF3);
const slateText = Color(0xFF475569);

ThemeData counsellorTheme() {
  final base = ThemeData(
    colorScheme: ColorScheme.fromSeed(seedColor: blue, surface: paper),
    scaffoldBackgroundColor: paper,
    useMaterial3: true,
  );
  const border = OutlineInputBorder(
    borderRadius: BorderRadius.all(Radius.circular(14)),
    borderSide: BorderSide(color: line),
  );
  return base.copyWith(
    appBarTheme: const AppBarTheme(
      backgroundColor: paper,
      foregroundColor: ink,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: false,
    ),
    inputDecorationTheme: const InputDecorationTheme(
      filled: true,
      fillColor: Colors.white,
      contentPadding: EdgeInsets.symmetric(horizontal: 14, vertical: 14),
      border: border,
      enabledBorder: border,
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.all(Radius.circular(14)),
        borderSide: BorderSide(color: blue, width: 1.4),
      ),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: blue,
        foregroundColor: Colors.white,
        padding: const EdgeInsets.symmetric(vertical: 16),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
        textStyle: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16),
      ),
    ),
    tabBarTheme: const TabBarThemeData(
      labelColor: blue,
      unselectedLabelColor: muted,
      indicatorColor: blue,
      dividerColor: line,
      labelStyle: TextStyle(fontWeight: FontWeight.w800),
      unselectedLabelStyle: TextStyle(fontWeight: FontWeight.w600),
    ),
  );
}

bool phoneUI(BuildContext context) => MediaQuery.sizeOf(context).width < 860;

ThemeData phoneTheme(ThemeData base) {
  final textTheme = GoogleFonts.plusJakartaSansTextTheme(base.textTheme).apply(
    bodyColor: midnight,
    displayColor: midnight,
  );
  return base.copyWith(
    scaffoldBackgroundColor: linen,
    textTheme: textTheme,
    colorScheme: ColorScheme.fromSeed(
      seedColor: midnight,
      primary: midnight,
      surface: Colors.white,
      secondary: bronze,
    ),
    appBarTheme: base.appBarTheme.copyWith(
      backgroundColor: Colors.white,
      foregroundColor: midnight,
      toolbarHeight: 58,
      surfaceTintColor: Colors.transparent,
      shape: const Border(bottom: BorderSide(color: hairline)),
      titleTextStyle: GoogleFonts.plusJakartaSans(
        fontSize: 18,
        fontWeight: FontWeight.w800,
        letterSpacing: -.4,
        color: midnight,
      ),
    ),
    bottomSheetTheme: const BottomSheetThemeData(
      backgroundColor: Colors.white,
      surfaceTintColor: Colors.transparent,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: midnight,
        foregroundColor: Colors.white,
        minimumSize: const Size(0, 48),
        padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 12),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
        textStyle: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14.5),
      ),
    ),
    inputDecorationTheme: base.inputDecorationTheme.copyWith(
      filled: true,
      fillColor: Colors.white,
      enabledBorder: const OutlineInputBorder(
        borderRadius: BorderRadius.all(Radius.circular(14)),
        borderSide: BorderSide(color: hairline),
      ),
      border: const OutlineInputBorder(
        borderRadius: BorderRadius.all(Radius.circular(14)),
        borderSide: BorderSide(color: hairline),
      ),
      focusedBorder: const OutlineInputBorder(
        borderRadius: BorderRadius.all(Radius.circular(14)),
        borderSide: BorderSide(color: emerald, width: 1.5),
      ),
    ),
    tabBarTheme: base.tabBarTheme.copyWith(
      labelColor: midnight,
      indicatorColor: gold,
      labelPadding: const EdgeInsets.symmetric(horizontal: 3),
    ),
  );
}
