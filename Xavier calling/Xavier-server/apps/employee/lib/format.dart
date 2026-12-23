const _months = {
  'Jan': 1,
  'Feb': 2,
  'Mar': 3,
  'Apr': 4,
  'May': 5,
  'Jun': 6,
  'Jul': 7,
  'Aug': 8,
  'Sep': 9,
  'Oct': 10,
  'Nov': 11,
  'Dec': 12,
};

DateTime? parseDesk(String? raw) {
  if (raw == null || raw == '—') return null;
  final match = RegExp(r'^(\d{2}) ([A-Za-z]{3}) (\d{4}), (\d{2}):(\d{2}) (AM|PM)$').firstMatch(raw.trim());
  if (match == null) return null;
  final month = _months[match.group(2)];
  if (month == null) return null;
  var hour = int.parse(match.group(4)!);
  final ampm = match.group(6);
  if (ampm == 'PM' && hour != 12) hour += 12;
  if (ampm == 'AM' && hour == 12) hour = 0;
  return DateTime(int.parse(match.group(3)!), month, int.parse(match.group(1)!), hour, int.parse(match.group(5)!));
}

String greeting() {
  final hour = DateTime.now().hour;
  if (hour < 12) return 'Good morning,';
  if (hour < 17) return 'Good afternoon,';
  return 'Good evening,';
}

String initials(String? name) {
  final parts = (name ?? '').trim().split(RegExp(r'\s+')).where((part) => part.isNotEmpty).toList();
  if (parts.isEmpty) return '?';
  if (parts.length == 1) return parts.first.substring(0, 1).toUpperCase();
  return (parts.first.substring(0, 1) + parts.last.substring(0, 1)).toUpperCase();
}

String prettyPhone(String? raw) {
  final digits = (raw ?? '').replaceAll(RegExp(r'\D'), '');
  var local = digits;
  if (local.length == 12 && local.startsWith('91')) local = local.substring(2);
  if (local.length == 10) return '+91 ${local.substring(0, 5)} ${local.substring(5)}';
  return raw ?? '';
}

String courseShort(String? course) {
  final value = (course ?? '').toLowerCase();
  if (value.contains('bachelor')) return 'BHM';
  if (value.contains('diploma')) return 'Diploma';
  return course ?? '';
}

String shortDate(String? raw) {
  final match = RegExp(r'^(\d{2}) ([A-Za-z]{3})').firstMatch((raw ?? '').trim());
  if (match == null) return '';
  return '${match.group(1)} ${match.group(2)}';
}

String duePretty(String? raw) {
  if (raw == null || raw == '—') return '';
  return raw.replaceFirst(RegExp(r' \d{4}'), '');
}

String freshWhen(String? raw) {
  final dt = parseDesk(raw);
  if (dt == null) return shortDate(raw);
  final now = DateTime.now();
  final today = DateTime(now.year, now.month, now.day);
  final day = DateTime(dt.year, dt.month, dt.day);
  if (day == today) return raw!.split(', ').last;
  if (day == today.subtract(const Duration(days: 1))) return 'Yesterday';
  return shortDate(raw);
}

String whenWord(String? raw) {
  final dt = parseDesk(raw);
  if (dt == null) return '';
  final now = DateTime.now();
  if (dt.isBefore(now)) return 'Overdue';
  final today = DateTime(now.year, now.month, now.day);
  final day = DateTime(dt.year, dt.month, dt.day);
  if (day == today) return 'Today';
  if (day == today.add(const Duration(days: 1))) return 'Tomorrow';
  return shortDate(raw);
}

String badgeText(Map<String, dynamic> lead, {bool history = false}) {
  if (!history && lead['hot'] == true) return 'HOT';
  final status = (lead['status'] ?? '').toString();
  if (status == 'NOT_INTERESTED') return 'NOT INTERESTED';
  return status.replaceAll('_', ' ');
}

String statusLabel(String? status) {
  switch (status) {
    case 'NOT_INTERESTED':
      return 'Not interested';
    case 'CLOSED':
      return 'Closed';
    case 'NEW':
      return 'New';
    case 'OPEN':
      return 'Open';
    default:
      return (status ?? '').replaceAll('_', ' ');
  }
}

String ownerLabel(Map<String, dynamic> lead) {
  if (lead['yours'] == true) return 'You';
  final owner = lead['owner']?.toString() ?? '';
  return owner.isEmpty ? '—' : owner;
}

const _cityAliases = {
  'ଭୁବନେଶ୍ୱର': 'Bhubaneswar',
  'ଭୁବନେଶ୍ବର': 'Bhubaneswar',
  'ଭୁବନେସର': 'Bhubaneswar',
  'भुवनेश्वर': 'Bhubaneswar',
  'bhubenswer': 'Bhubaneswar',
  'bhubneswar': 'Bhubaneswar',
  'bbsr': 'Bhubaneswar',
  'କଟକ': 'Cuttack',
  'कटक': 'Cuttack',
  'ପୁରୀ': 'Puri',
  'पुरी': 'Puri',
  'ରାଉରକେଲା': 'Rourkela',
  'राउरकेला': 'Rourkela',
  'ସମ୍ବଲପୁର': 'Sambalpur',
  'संबलपुर': 'Sambalpur',
  'ବ୍ରହ୍ମପୁର': 'Berhampur',
  'बरहामपुर': 'Berhampur',
  'ବାଲେଶ୍ୱର': 'Balasore',
  'ବାଲେଶ୍ବର': 'Balasore',
  'ଭଦ୍ରକ': 'Bhadrak',
  'ଯାଜପୁର': 'Jajpur',
  'ଖୋର୍ଦ୍ଧା': 'Khordha',
  'ଖୋର୍ଧା': 'Khordha',
  'ଅନୁଗୁଳ': 'Angul',
  'ଅନଗୁଳ': 'Angul',
  'କେନ୍ଦ୍ରାପଡ଼ା': 'Kendrapara',
  'କେନ୍ଦ୍ରାପଡା': 'Kendrapara',
  'ଜଗତସିଂହପୁର': 'Jagatsinghpur',
  'ଢେଙ୍କାନାଳ': 'Dhenkanal',
  'କୋରାପୁଟ': 'Koraput',
  'ରାୟଗଡ଼ା': 'Rayagada',
  'ରାୟଗଡା': 'Rayagada',
  'ବାରିପଦା': 'Baripada',
  'ଝାରସୁଗୁଡ଼ା': 'Jharsuguda',
  'ଝାରସୁଗୁଡା': 'Jharsuguda',
  'ପାରାଦ୍ୱୀପ': 'Paradip',
  'ପାରାଦୀପ': 'Paradip',
  'କେନ୍ଦୁଝର': 'Keonjhar',
  'ବଲାଙ୍ଗୀର': 'Balangir',
  'ବଲାଙ୍ଗିର': 'Balangir',
  'କଲିକତା': 'Kolkata',
  'କୋଲକାତା': 'Kolkata',
  'कोलकाता': 'Kolkata',
  'ଦିଲ୍ଲୀ': 'Delhi',
  'दिल्ली': 'Delhi',
  'ବେଙ୍ଗାଲୁରୁ': 'Bengaluru',
  'ହାଇଦ୍ରାବାଦ': 'Hyderabad',
  'ମୁମ୍ବାଇ': 'Mumbai',
  'ରାଞ୍ଚି': 'Ranchi',
  'ରାୟପୁର': 'Raipur',
  'ପାଟନା': 'Patna',
};

String englishCity(String? raw) {
  final clean = (raw ?? '').trim().replaceAll(RegExp(r'\s+'), ' ');
  if (clean.isEmpty) return '';
  final lower = clean.toLowerCase();
  for (final entry in _cityAliases.entries) {
    if (lower.contains(entry.key.toLowerCase())) return entry.value;
  }
  return clean;
}

String englishBestTime(String? raw) {
  final clean = (raw ?? '').trim();
  if (clean.isEmpty) return '';
  if (!RegExp(r'[\u0900-\u097F\u0B00-\u0B7F]').hasMatch(clean)) return clean;
  if (RegExp(r'ଆପଣ କୁହନ୍ତୁ|ଯେତେବେଳେ|ଯେକୌଣସି|ଅସୁବିଧା ନାହିଁ|कभी भी|आप बताइए').hasMatch(clean)) {
    return 'Anytime';
  }
  if (RegExp(r'ସକାଳ|सुबह').hasMatch(clean)) return 'Morning';
  if (RegExp(r'ଦିନ|ଅପରାହ୍ନ|दोपहर').hasMatch(clean)) return 'Afternoon';
  if (RegExp(r'ସନ୍ଧ୍ୟା|ଶାମ|शाम').hasMatch(clean)) return 'Evening';
  if (RegExp(r'ରାତି|रात').hasMatch(clean)) return 'Night';
  return 'Anytime';
}
