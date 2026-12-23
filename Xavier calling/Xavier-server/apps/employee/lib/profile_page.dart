import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:google_fonts/google_fonts.dart';

import 'api.dart';
import 'format.dart';
import 'legal_page.dart';
import 'login_page.dart';
import 'notify.dart';
import 'photo_picker.dart';
import 'theme.dart';
import 'toast.dart';
import 'widgets.dart';

class ProfilePage extends StatefulWidget {
  const ProfilePage({
    super.key,
    this.initialSummary,
    this.initialProfile,
    this.skipInitialFetch = false,
  });

  final Map<String, dynamic>? initialSummary;
  final Map<String, dynamic>? initialProfile;
  final bool skipInitialFetch;

  @override
  State<ProfilePage> createState() => _ProfilePageState();
}

class _ProfilePageState extends State<ProfilePage> {
  Map<String, dynamic>? profile;
  bool loading = false;
  String? error;
  bool savingDuty = false;
  bool photoBusy = false;
  bool notifBusy = false;

  @override
  void initState() {
    super.initState();
    profile = widget.initialProfile != null ? Map<String, dynamic>.from(widget.initialProfile!) : null;
    if (!widget.skipInitialFetch) {
      _load();
    }
  }

  Future<void> _load() async {
    setState(() {
      loading = profile == null;
      error = null;
    });
    try {
      final data = await Api.I.get('/me');
      if (!mounted) return;
      setState(() {
        profile = data;
        loading = false;
        error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        loading = false;
        error = e.toString();
      });
    }
  }

  String _str(String key, {String fallback = ''}) {
    final val = profile?[key]?.toString().trim() ?? '';
    if (val.isNotEmpty) return val;
    return fallback;
  }

  int _summaryInt(String key) {
    final val = widget.initialSummary?[key];
    if (val is num) return val.toInt();
    return 0;
  }

  String _currentAvatarUrl() {
    if (profile != null && profile!.containsKey('avatarUrl')) {
      return profile!['avatarUrl']?.toString().trim() ?? '';
    }
    return (Api.I.avatarUrl ?? '').trim();
  }

  Future<void> _toggleDuty(bool nextValue) async {
    if (savingDuty) return;
    setState(() => savingDuty = true);
    try {
      final resp = await Api.I.post('/profile/availability', {'available': nextValue});
      if (!mounted) return;
      setState(() {
        profile = {...?profile, 'available': resp['available'] ?? nextValue};
      });
      showAppToast(
        context,
        nextValue ? 'Duty status set to Active. New leads will assign to you.' : 'Duty status paused.',
      );
    } catch (e) {
      if (mounted) showAppToast(context, e.toString(), error: true);
    } finally {
      if (mounted) setState(() => savingDuty = false);
    }
  }

  Future<void> _toggleNotifications() async {
    if (notifBusy) return;
    setState(() => notifBusy = true);
    try {
      await NotificationService.I.sendTestAlert();
      if (!mounted) return;
      final granted = NotificationService.I.permissionGranted.value;
      showAppToast(
        context,
        granted
            ? 'Test alert sent. Mobile notifications are active.'
            : 'Enable notifications in your device settings to receive alerts.',
        error: !granted,
      );
    } finally {
      if (mounted) setState(() => notifBusy = false);
    }
  }

  Future<void> _copy(String label, String value) async {
    if (value.trim().isEmpty || value == '—') return;
    await Clipboard.setData(ClipboardData(text: value.trim()));
    if (mounted) showAppToast(context, '$label copied.');
  }

  Future<void> _pickAndUploadPhoto(PhotoSource source) async {
    if (photoBusy) return;
    Navigator.of(context).pop();
    try {
      final bytes = await pickProfilePhoto(source);
      if (bytes == null || bytes.isEmpty || !mounted) return;
      if (bytes.length > 2 * 1024 * 1024) {
        showAppToast(context, 'Selected photo is too large. Please pick one under 2 MB.', error: true);
        return;
      }
      setState(() => photoBusy = true);
      final encoded = base64Encode(bytes);
      final resp = await Api.I.post('/profile/photo', {'photo': encoded});
      final nextUrl = resp['avatarUrl']?.toString().trim();
      await Api.I.setAvatarUrl(nextUrl);
      if (!mounted) return;
      setState(() {
        profile = {...?profile, 'avatarUrl': nextUrl};
        photoBusy = false;
      });
      showAppToast(context, 'Profile photo updated.');
    } catch (e) {
      if (!mounted) return;
      setState(() => photoBusy = false);
      showAppToast(context, e.toString(), error: true);
    }
  }

  Future<void> _removePhoto() async {
    if (photoBusy) return;
    Navigator.of(context).pop();
    setState(() => photoBusy = true);
    try {
      await Api.I.delete('/profile/photo');
      await Api.I.setAvatarUrl(null);
      if (!mounted) return;
      setState(() {
        profile = {...?profile, 'avatarUrl': null};
        photoBusy = false;
      });
      showAppToast(context, 'Profile photo removed.');
    } catch (e) {
      if (!mounted) return;
      setState(() => photoBusy = false);
      showAppToast(context, e.toString(), error: true);
    }
  }

  void _openFullPhotoPreview(String resolvedUrl, String name) {
    Navigator.of(context).pop();
    showDialog<void>(
      context: context,
      builder: (ctx) => Dialog(
        backgroundColor: midnight,
        insetPadding: const EdgeInsets.all(20),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24)),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: GoogleFonts.fraunces(color: Colors.white, fontSize: 19, fontWeight: FontWeight.w700),
                    ),
                  ),
                  IconButton(
                    onPressed: () => Navigator.pop(ctx),
                    icon: const Icon(Icons.close_rounded, color: Colors.white70),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              ClipRRect(
                borderRadius: BorderRadius.circular(18),
                child: AspectRatio(
                  aspectRatio: 1,
                  child: InteractiveViewer(
                    child: Image.network(
                      resolvedUrl,
                      fit: BoxFit.cover,
                      errorBuilder: (_, _, _) => Center(
                        child: InitialAvatar(name: name, size: 112),
                      ),
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _openPhotoSheet(String name, String rawAvatarUrl) {
    final resolved = Api.I.resolveUrl(rawAvatarUrl);
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.white,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(26))),
      builder: (ctx) => SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 40,
                height: 4,
                decoration: BoxDecoration(color: const Color(0xFFD5DCE6), borderRadius: BorderRadius.circular(4)),
              ),
              const SizedBox(height: 16),
              Container(
                padding: const EdgeInsets.all(3),
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  border: Border.all(color: gold.withValues(alpha: 0.7), width: 2),
                ),
                child: InitialAvatar(name: name, size: 76, avatarUrl: rawAvatarUrl),
              ),
              const SizedBox(height: 12),
              Text(
                'Profile Photo',
                style: GoogleFonts.fraunces(fontSize: 21, fontWeight: FontWeight.w700, color: midnight),
              ),
              const SizedBox(height: 4),
              const Text(
                'Your photo appears on your admissions desk header and profile.',
                textAlign: TextAlign.center,
                style: TextStyle(color: muted, fontSize: 12.5, fontWeight: FontWeight.w500),
              ),
              const SizedBox(height: 16),
              if (resolved != null) ...[
                _SheetOptionTile(
                  icon: Icons.fullscreen_rounded,
                  iconBg: const Color(0xFFEDF2FF),
                  iconColor: blue,
                  title: 'View Full Photo',
                  subtitle: 'Preview your current profile picture',
                  onTap: () => _openFullPhotoPreview(resolved, name),
                ),
                const SizedBox(height: 8),
              ],
              _SheetOptionTile(
                icon: Icons.photo_library_outlined,
                iconBg: emeraldSoft,
                iconColor: emerald,
                title: 'Choose from Gallery',
                subtitle: 'Pick a clear headshot or portrait image',
                onTap: () => _pickAndUploadPhoto(PhotoSource.gallery),
              ),
              const SizedBox(height: 8),
              _SheetOptionTile(
                icon: Icons.photo_camera_outlined,
                iconBg: const Color(0xFFFEF4E2),
                iconColor: bronze,
                title: 'Take a Photo',
                subtitle: 'Capture a new photo using your camera',
                onTap: () => _pickAndUploadPhoto(PhotoSource.camera),
              ),
              if (resolved != null) ...[
                const SizedBox(height: 8),
                _SheetOptionTile(
                  icon: Icons.delete_outline_rounded,
                  iconBg: const Color(0xFFFFF1F2),
                  iconColor: danger,
                  title: 'Remove Photo',
                  titleColor: danger,
                  subtitle: 'Switch back to your name initials avatar',
                  onTap: _removePhoto,
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _openEditProfileDialog(String currentName, String currentPhone) async {
    final nameCtrl = TextEditingController(text: currentName == 'Xavier Staff' ? '' : currentName);
    final phoneCtrl = TextEditingController(text: currentPhone == '—' ? '' : currentPhone);
    String? formError;
    bool saving = false;

    final saved = await showDialog<Map<String, dynamic>>(
      context: context,
      barrierDismissible: !saving,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) => AlertDialog(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(22)),
          title: Text(
            'Edit Profile Details',
            style: GoogleFonts.fraunces(fontSize: 20, fontWeight: FontWeight.w700, color: midnight),
          ),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                TextField(
                  controller: nameCtrl,
                  textCapitalization: TextCapitalization.words,
                  decoration: const InputDecoration(
                    labelText: 'Full Name',
                    hintText: 'e.g. Meera Das',
                  ),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: phoneCtrl,
                  keyboardType: TextInputType.phone,
                  decoration: const InputDecoration(
                    labelText: 'Phone Number',
                    hintText: 'e.g. +91 99000 00001',
                  ),
                ),
                if (formError != null) ...[
                  const SizedBox(height: 10),
                  Text(formError!, style: const TextStyle(color: danger, fontSize: 12.5, fontWeight: FontWeight.w600)),
                ],
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: saving ? null : () => Navigator.pop(ctx),
              child: const Text('Cancel'),
            ),
            FilledButton(
              onPressed: saving
                  ? null
                  : () async {
                      final cleanName = nameCtrl.text.trim();
                      final cleanPhone = phoneCtrl.text.trim();
                      if (cleanName.length < 2) {
                        setModalState(() => formError = 'Please enter at least 2 characters for your name.');
                        return;
                      }
                      setModalState(() {
                        saving = true;
                        formError = null;
                      });
                      try {
                        final resp = await Api.I.post('/profile', {
                          'name': cleanName,
                          if (cleanPhone.isNotEmpty) 'phone': cleanPhone,
                        });
                        if (ctx.mounted) Navigator.pop(ctx, resp);
                      } catch (e) {
                        setModalState(() {
                          saving = false;
                          formError = e.toString();
                        });
                      }
                    },
              child: saving
                  ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                  : const Text('Save Changes'),
            ),
          ],
        ),
      ),
    );
    nameCtrl.dispose();
    phoneCtrl.dispose();

    if (saved != null && mounted) {
      final updatedName = saved['name']?.toString().trim();
      final updatedPhone = saved['phone']?.toString().trim();
      if (updatedName != null && updatedName.isNotEmpty) {
        await Api.I.setUserName(updatedName);
      }
      if (!mounted) return;
      setState(() {
        profile = {
          ...?profile,
          if (updatedName != null && updatedName.isNotEmpty) 'name': updatedName,
          if (updatedPhone != null && updatedPhone.isNotEmpty) 'phone': updatedPhone,
        };
      });
      showAppToast(context, 'Profile details updated.');
    }
  }

  Future<void> _signOut() async {
    try {
      await Api.I.post('/logout');
    } catch (_) {}
    await Api.I.clearSession();
    if (!mounted) return;
    Navigator.pushAndRemoveUntil(context, MaterialPageRoute(builder: (_) => const LoginPage()), (_) => false);
  }

  @override
  Widget build(BuildContext context) {
    final cachedName = (Api.I.userName ?? '').trim();
    final summaryName = (widget.initialSummary?['name'] ?? '').toString().trim();
    final name = _str('name', fallback: summaryName.isNotEmpty ? summaryName : (cachedName.isNotEmpty ? cachedName : 'Xavier Staff'));
    final email = _str('email', fallback: 'Not configured');
    final roleLabel = _str('roleLabel', fallback: 'Admissions Counsellor');
    final rawPhone = _str('phone');
    final phone = rawPhone.isEmpty ? 'Not assigned' : prettyPhone(rawPhone);
    final rawAvatarUrl = _currentAvatarUrl();
    final hasPhoto = Api.I.resolveUrl(rawAvatarUrl) != null;
    final staffId = _str('id', fallback: '—');
    final college = _str('college', fallback: 'Xavier Hotel Management');
    final campus = _str('campus', fallback: 'Bhubaneswar');
    final intake = _str('intake', fallback: '2026-27');
    final callingWindow = _str('callingWindow', fallback: '24 hours IST');
    final joinedAt = _str('joinedAt', fallback: '—');
    final bool? available = profile?['available'] is bool ? profile!['available'] as bool : null;
    final counsellorId = _str('counsellorId');
    final isCounsellor = counsellorId.isNotEmpty || available != null;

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
          'My Profile',
          style: GoogleFonts.fraunces(color: midnight, fontWeight: FontWeight.w700, fontSize: 21),
        ),
        bottom: const PreferredSize(
          preferredSize: Size.fromHeight(1),
          child: Divider(height: 1, thickness: 1, color: hairline),
        ),
      ),
      body: RefreshIndicator(
        onRefresh: widget.skipInitialFetch ? () async {} : _load,
        color: emerald,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 36),
          children: [
            if (loading)
              const Padding(
                padding: EdgeInsets.symmetric(vertical: 48),
                child: Center(child: CircularProgressIndicator()),
              )
            else if (error != null && profile == null)
              Padding(
                padding: const EdgeInsets.only(bottom: 14),
                child: ConnectionRetryCard(message: error!, onRetry: _load),
              )
            else ...[
              if (error != null) ...[
                Container(
                  margin: const EdgeInsets.only(bottom: 14),
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: const Color(0xFFFFF4E5),
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(color: gold.withValues(alpha: 0.45)),
                  ),
                  child: Row(
                    children: [
                      const Icon(Icons.wifi_off_rounded, color: bronze, size: 18),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          'Showing cached profile · $error',
                          style: const TextStyle(color: midnight, fontSize: 12.5, fontWeight: FontWeight.w600),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
              _HeroProfileCard(
                name: name,
                roleLabel: roleLabel,
                campus: campus,
                avatarUrl: rawAvatarUrl,
                hasPhoto: hasPhoto,
                photoBusy: photoBusy,
                isCounsellor: isCounsellor,
                available: available,
                savingDuty: savingDuty,
                onAvatarTap: () => _openPhotoSheet(name, rawAvatarUrl),
                onToggleDuty: _toggleDuty,
              ),
              const SizedBox(height: 16),
              Container(
                padding: const EdgeInsets.symmetric(vertical: 14, horizontal: 12),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(20),
                  border: Border.all(color: hairline),
                ),
                child: Row(
                  children: [
                    _MetricItem(value: _summaryInt('openLeads'), label: 'Open', accent: midnight),
                    const _MetricDivider(),
                    _MetricItem(value: _summaryInt('hot'), label: 'Hot', accent: danger),
                    const _MetricDivider(),
                    _MetricItem(value: _summaryInt('followUps'), label: 'Callbacks', accent: emerald),
                    const _MetricDivider(),
                    _MetricItem(value: _summaryInt('aiCalls'), label: 'Calls', accent: const Color(0xFF1D4ED8)),
                  ],
                ),
              ),
              const SizedBox(height: 20),
              Padding(
                padding: const EdgeInsets.fromLTRB(4, 0, 0, 8),
                child: Row(
                  children: [
                    const Expanded(
                      child: Text(
                        'ACCOUNT DETAILS',
                        style: TextStyle(color: muted, fontSize: 11.5, fontWeight: FontWeight.w800, letterSpacing: 1.0),
                      ),
                    ),
                    TextButton.icon(
                      key: const ValueKey('edit-profile-btn'),
                      onPressed: () => _openEditProfileDialog(name, rawPhone),
                      icon: const Icon(Icons.edit_outlined, size: 15),
                      label: const Text('Edit'),
                      style: TextButton.styleFrom(
                        foregroundColor: emerald,
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                        minimumSize: Size.zero,
                        tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                        textStyle: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
                      ),
                    ),
                  ],
                ),
              ),
              _InsetGroup(
                children: [
                  _DetailRow(
                    icon: Icons.person_outline_rounded,
                    label: 'Full Name',
                    value: name,
                  ),
                  _DetailRow(
                    icon: Icons.email_outlined,
                    label: 'Work Email',
                    value: email,
                    onCopy: () => _copy('Email', email),
                  ),
                  _DetailRow(
                    icon: Icons.phone_outlined,
                    label: 'Phone Number',
                    value: phone,
                    onCopy: rawPhone.isEmpty ? null : () => _copy('Phone', phone),
                  ),
                  _DetailRow(
                    icon: Icons.badge_outlined,
                    label: 'Role',
                    value: roleLabel,
                  ),
                  _PhotoStatusRow(
                    name: name,
                    avatarUrl: rawAvatarUrl,
                    hasPhoto: hasPhoto,
                    busy: photoBusy,
                    onTap: () => _openPhotoSheet(name, rawAvatarUrl),
                  ),
                  _DetailRow(
                    icon: Icons.fingerprint_rounded,
                    label: 'Staff ID',
                    value: staffId,
                    monospace: true,
                    onCopy: staffId == '—' ? null : () => _copy('Staff ID', staffId),
                  ),
                ],
              ),
              const SizedBox(height: 18),
              const _SectionLabel('CAMPUS & ADMISSIONS DESK'),
              _InsetGroup(
                children: [
                  _DetailRow(
                    icon: Icons.school_outlined,
                    label: 'Campus',
                    value: '$college · $campus',
                  ),
                  _DetailRow(
                    icon: Icons.calendar_today_outlined,
                    label: 'Intake Batch',
                    value: intake,
                  ),
                  _DetailRow(
                    icon: Icons.schedule_rounded,
                    label: 'Calling Window',
                    value: callingWindow,
                  ),
                  _DetailRow(
                    icon: Icons.verified_user_outlined,
                    label: 'Joined Desk',
                    value: joinedAt,
                  ),
                ],
              ),
              const SizedBox(height: 18),
              const _SectionLabel('APP & ALERTS'),
              _InsetGroup(
                children: [
                  ValueListenableBuilder<bool>(
                    valueListenable: NotificationService.I.permissionGranted,
                    builder: (_, granted, _) => _ActionRow(
                      icon: granted ? Icons.notifications_active_outlined : Icons.notifications_off_outlined,
                      iconColor: granted ? emerald : bronze,
                      iconBg: granted ? emeraldSoft : const Color(0xFFFEF4E2),
                      title: 'Mobile Lockscreen Alerts',
                      subtitle: granted ? 'Enabled · Tap to send a test alert' : 'Off · Tap to enable lockscreen alerts',
                      trailing: notifBusy
                          ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
                          : const Icon(Icons.chevron_right_rounded, color: muted),
                      onTap: _toggleNotifications,
                    ),
                  ),
                  _ActionRow(
                    icon: Icons.history_rounded,
                    iconColor: midnight,
                    iconBg: linen,
                    title: 'Recent Call Activity',
                    subtitle: 'View voice bridge & call outcomes',
                    trailing: const Icon(Icons.chevron_right_rounded, color: muted),
                    onTap: () => openRecentCallsSheet(context),
                  ),
                ],
              ),
              const SizedBox(height: 18),
              const _SectionLabel('LEGAL & COMPLIANCE'),
              _InsetGroup(
                children: [
                  _ActionRow(
                    icon: Icons.privacy_tip_outlined,
                    iconColor: emerald,
                    iconBg: emeraldSoft,
                    title: 'Privacy Policy',
                    subtitle: 'How student enquiry, call & photo data is protected',
                    trailing: const Icon(Icons.chevron_right_rounded, color: muted),
                    onTap: () => Navigator.of(context).push(
                      MaterialPageRoute(builder: (_) => const LegalPage(initialTab: LegalTab.privacy)),
                    ),
                  ),
                  _ActionRow(
                    icon: Icons.gavel_outlined,
                    iconColor: bronze,
                    iconBg: const Color(0xFFFEF4E2),
                    title: 'Terms & Conditions',
                    subtitle: 'Authorised staff usage & calling conduct rules',
                    trailing: const Icon(Icons.chevron_right_rounded, color: muted),
                    onTap: () => Navigator.of(context).push(
                      MaterialPageRoute(builder: (_) => const LegalPage(initialTab: LegalTab.terms)),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 22),
              OutlinedButton.icon(
                onPressed: _signOut,
                icon: const Icon(Icons.logout_rounded, size: 18),
                label: const Text('Sign out'),
                style: OutlinedButton.styleFrom(
                  foregroundColor: danger,
                  backgroundColor: Colors.white,
                  side: BorderSide(color: danger.withValues(alpha: 0.35)),
                  padding: const EdgeInsets.symmetric(vertical: 15),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
                  textStyle: const TextStyle(fontSize: 15, fontWeight: FontWeight.w800),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _HeroProfileCard extends StatelessWidget {
  const _HeroProfileCard({
    required this.name,
    required this.roleLabel,
    required this.campus,
    required this.avatarUrl,
    required this.hasPhoto,
    required this.photoBusy,
    required this.isCounsellor,
    required this.available,
    required this.savingDuty,
    required this.onAvatarTap,
    required this.onToggleDuty,
  });

  final String name;
  final String roleLabel;
  final String campus;
  final String avatarUrl;
  final bool hasPhoto;
  final bool photoBusy;
  final bool isCounsellor;
  final bool? available;
  final bool savingDuty;
  final VoidCallback onAvatarTap;
  final ValueChanged<bool> onToggleDuty;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [midnight, Color(0xFF103B2A)],
        ),
        borderRadius: BorderRadius.circular(24),
        boxShadow: [
          BoxShadow(
            color: midnight.withValues(alpha: 0.16),
            blurRadius: 20,
            offset: const Offset(0, 10),
          ),
        ],
      ),
      child: Column(
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              Semantics(
                button: true,
                label: 'Update profile photo',
                child: Tooltip(
                  message: 'Update profile photo',
                  child: GestureDetector(
                    key: const ValueKey('profile-avatar-tap'),
                    onTap: photoBusy ? null : onAvatarTap,
                    child: Stack(
                      clipBehavior: Clip.none,
                      children: [
                        Container(
                          padding: const EdgeInsets.all(2.5),
                          decoration: BoxDecoration(
                            shape: BoxShape.circle,
                            border: Border.all(color: honey.withValues(alpha: 0.72), width: 2),
                          ),
                          child: InitialAvatar(name: name, size: 68, avatarUrl: avatarUrl),
                        ),
                        if (photoBusy)
                          Positioned.fill(
                            child: Container(
                              decoration: BoxDecoration(
                                color: midnight.withValues(alpha: 0.55),
                                shape: BoxShape.circle,
                              ),
                              alignment: Alignment.center,
                              child: const SizedBox(
                                width: 22,
                                height: 22,
                                child: CircularProgressIndicator(strokeWidth: 2.2, color: honey),
                              ),
                            ),
                          )
                        else
                          Positioned(
                            right: -2,
                            bottom: -2,
                            child: Container(
                              width: 26,
                              height: 26,
                              decoration: BoxDecoration(
                                color: honey,
                                shape: BoxShape.circle,
                                border: Border.all(color: midnight, width: 2),
                              ),
                              child: const Icon(Icons.camera_alt_rounded, size: 13.5, color: midnight),
                            ),
                          ),
                      ],
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      name,
                      maxLines: 2,
                      softWrap: true,
                      style: GoogleFonts.fraunces(
                        color: Colors.white,
                        fontSize: 22,
                        fontWeight: FontWeight.w700,
                        height: 1.12,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      '$roleLabel · $campus',
                      maxLines: 2,
                      softWrap: true,
                      style: const TextStyle(color: Colors.white70, fontSize: 13, fontWeight: FontWeight.w500, height: 1.25),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Align(
            alignment: Alignment.centerLeft,
            child: Wrap(
              spacing: 8,
              runSpacing: 6,
              children: [
                const _HeroBadge(
                  icon: Icons.verified_rounded,
                  label: 'Verified Staff',
                  color: callGreen,
                ),
                if (isCounsellor)
                  _HeroBadge(
                    icon: Icons.circle,
                    label: (available ?? true) ? 'On Duty' : 'Away',
                    color: (available ?? true) ? callGreen : honey,
                  ),
                InkWell(
                  key: const ValueKey('hero-photo-pill'),
                  onTap: photoBusy ? null : onAvatarTap,
                  borderRadius: BorderRadius.circular(999),
                  child: _HeroBadge(
                    icon: hasPhoto ? Icons.photo_camera_rounded : Icons.add_a_photo_outlined,
                    label: hasPhoto ? 'Change Photo' : 'Add Photo',
                    color: honey,
                  ),
                ),
              ],
            ),
          ),
          if (isCounsellor && available != null) ...[
            const SizedBox(height: 16),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
              decoration: BoxDecoration(
                color: Colors.white.withValues(alpha: 0.08),
                borderRadius: BorderRadius.circular(16),
                border: Border.all(color: Colors.white.withValues(alpha: 0.12)),
              ),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          available! ? 'Duty Status · Active' : 'Duty Status · Off Duty',
                          style: const TextStyle(color: Colors.white, fontSize: 13.5, fontWeight: FontWeight.w700),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          available!
                              ? 'New leads auto-assign to your desk'
                              : 'Paused for manual reassignment',
                          style: const TextStyle(color: Colors.white70, fontSize: 11.5),
                        ),
                      ],
                    ),
                  ),
                  if (savingDuty)
                    const SizedBox(
                      width: 22,
                      height: 22,
                      child: CircularProgressIndicator(strokeWidth: 2, color: honey),
                    )
                  else
                    Switch.adaptive(
                      value: available!,
                      activeThumbColor: Colors.white,
                      activeTrackColor: callGreen,
                      onChanged: onToggleDuty,
                    ),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _HeroBadge extends StatelessWidget {
  const _HeroBadge({required this.icon, required this.label, required this.color});
  final IconData icon;
  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.16),
        borderRadius: BorderRadius.circular(999),
        border: Border.all(color: color.withValues(alpha: 0.35)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 11, color: color),
          const SizedBox(width: 4),
          Flexible(
            child: Text(
              label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w700),
            ),
          ),
        ],
      ),
    );
  }
}

class _MetricItem extends StatelessWidget {
  const _MetricItem({required this.value, required this.label, required this.accent});
  final int value;
  final String label;
  final Color accent;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 4),
        child: Column(
          children: [
            FittedBox(
              fit: BoxFit.scaleDown,
              child: Text(
                '$value',
                style: GoogleFonts.fraunces(color: accent, fontSize: 22, fontWeight: FontWeight.w800),
              ),
            ),
            const SizedBox(height: 2),
            FittedBox(
              fit: BoxFit.scaleDown,
              child: Text(label, style: const TextStyle(color: muted, fontSize: 11.5, fontWeight: FontWeight.w600)),
            ),
          ],
        ),
      ),
    );
  }
}

class _MetricDivider extends StatelessWidget {
  const _MetricDivider();

  @override
  Widget build(BuildContext context) {
    return Container(width: 1, height: 28, color: hairline);
  }
}

class _SectionLabel extends StatelessWidget {
  const _SectionLabel(this.title);
  final String title;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(4, 0, 4, 8),
      child: Text(
        title,
        style: const TextStyle(color: muted, fontSize: 11.5, fontWeight: FontWeight.w800, letterSpacing: 1.0),
      ),
    );
  }
}

class _InsetGroup extends StatelessWidget {
  const _InsetGroup({required this.children});
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: hairline),
      ),
      child: Column(
        children: [
          for (var i = 0; i < children.length; i++) ...[
            if (i > 0) const Divider(height: 1, thickness: 1, indent: 56, color: hairline),
            children[i],
          ],
        ],
      ),
    );
  }
}

class _DetailRow extends StatelessWidget {
  const _DetailRow({
    required this.icon,
    required this.label,
    required this.value,
    this.monospace = false,
    this.onCopy,
  });

  final IconData icon;
  final String label;
  final String value;
  final bool monospace;
  final VoidCallback? onCopy;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Container(
            width: 34,
            height: 34,
            decoration: BoxDecoration(
              color: emeraldSoft,
              borderRadius: BorderRadius.circular(10),
            ),
            child: Icon(icon, size: 17, color: emerald),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  label,
                  style: const TextStyle(color: muted, fontSize: 11.5, fontWeight: FontWeight.w600),
                ),
                const SizedBox(height: 2),
                Text(
                  value,
                  softWrap: true,
                  style: TextStyle(
                    color: midnight,
                    fontSize: monospace ? 12.5 : 14,
                    fontWeight: FontWeight.w700,
                    fontFamily: monospace ? 'monospace' : null,
                  ),
                ),
              ],
            ),
          ),
          if (onCopy != null) ...[
            const SizedBox(width: 8),
            IconButton(
              tooltip: 'Copy $label',
              onPressed: onCopy,
              icon: const Icon(Icons.copy_rounded, size: 16, color: muted),
              constraints: const BoxConstraints(minWidth: 34, minHeight: 34),
              padding: EdgeInsets.zero,
            ),
          ],
        ],
      ),
    );
  }
}

class _PhotoStatusRow extends StatelessWidget {
  const _PhotoStatusRow({
    required this.name,
    required this.avatarUrl,
    required this.hasPhoto,
    required this.busy,
    required this.onTap,
  });

  final String name;
  final String avatarUrl;
  final bool hasPhoto;
  final bool busy;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: busy ? null : onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
        child: Row(
          children: [
            InitialAvatar(name: name, size: 34, avatarUrl: avatarUrl),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text(
                    'Profile Photo',
                    style: TextStyle(color: muted, fontSize: 11.5, fontWeight: FontWeight.w600),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    hasPhoto ? 'Custom photo active · Tap to update or view' : 'Not set · Tap to upload photo',
                    style: const TextStyle(color: midnight, fontSize: 13.5, fontWeight: FontWeight.w700),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 8),
            if (busy)
              const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
            else
              const Icon(Icons.chevron_right_rounded, color: muted),
          ],
        ),
      ),
    );
  }
}

class _ActionRow extends StatelessWidget {
  const _ActionRow({
    required this.icon,
    required this.iconColor,
    required this.iconBg,
    required this.title,
    required this.subtitle,
    required this.trailing,
    required this.onTap,
  });

  final IconData icon;
  final Color iconColor;
  final Color iconBg;
  final String title;
  final String subtitle;
  final Widget trailing;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
        child: Row(
          children: [
            Container(
              width: 34,
              height: 34,
              decoration: BoxDecoration(
                color: iconBg,
                borderRadius: BorderRadius.circular(10),
              ),
              child: Icon(icon, size: 17, color: iconColor),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title, style: const TextStyle(color: midnight, fontSize: 14, fontWeight: FontWeight.w700)),
                  const SizedBox(height: 2),
                  Text(
                    subtitle,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(color: muted, fontSize: 12, fontWeight: FontWeight.w500),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 8),
            trailing,
          ],
        ),
      ),
    );
  }
}

class _SheetOptionTile extends StatelessWidget {
  const _SheetOptionTile({
    required this.icon,
    required this.iconBg,
    required this.iconColor,
    required this.title,
    required this.subtitle,
    required this.onTap,
    this.titleColor = midnight,
  });

  final IconData icon;
  final Color iconBg;
  final Color iconColor;
  final String title;
  final String subtitle;
  final Color titleColor;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: linen,
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
          child: Row(
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: iconBg,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(icon, color: iconColor, size: 20),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(title, style: TextStyle(color: titleColor, fontSize: 14.5, fontWeight: FontWeight.w700)),
                    const SizedBox(height: 2),
                    Text(subtitle, style: const TextStyle(color: muted, fontSize: 12, fontWeight: FontWeight.w500)),
                  ],
                ),
              ),
              const Icon(Icons.chevron_right_rounded, color: muted, size: 20),
            ],
          ),
        ),
      ),
    );
  }
}
