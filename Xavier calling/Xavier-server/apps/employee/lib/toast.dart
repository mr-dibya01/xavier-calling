import 'dart:async';

import 'package:flutter/material.dart';

import 'theme.dart';

class _ToastItem {
  _ToastItem({required this.id, required this.message, required this.error});
  final UniqueKey id;
  final String message;
  final bool error;
}

class AppToasts {
  static OverlayEntry? _entry;
  static final List<_ToastItem> _items = [];

  static void show(BuildContext context, String message, {bool error = false}) {
    final overlay = Overlay.maybeOf(context, rootOverlay: true);
    if (overlay == null || message.trim().isEmpty) return;
    final item = _ToastItem(id: UniqueKey(), message: message.trim(), error: error);
    _items.add(item);
    _entry ??= OverlayEntry(builder: (ctx) {
      final pad = MediaQuery.paddingOf(ctx);
      return Positioned(
        top: pad.top + 12,
        right: 12,
        width: (MediaQuery.sizeOf(ctx).width - 24).clamp(0.0, 320.0),
        child: Material(
          color: Colors.transparent,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              for (final row in List<_ToastItem>.from(_items))
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: _ToastCard(item: row, onClose: () => dismiss(row.id)),
                ),
            ],
          ),
        ),
      );
    });
    if (_entry!.mounted) {
      _entry!.markNeedsBuild();
    } else {
      overlay.insert(_entry!);
    }
    Timer(Duration(milliseconds: error ? 7000 : 4200), () => dismiss(item.id));
  }

  static void dismiss(Key id) {
    final before = _items.length;
    _items.removeWhere((row) => row.id == id);
    if (_items.length == before) return;
    if (_items.isEmpty) {
      _entry?.remove();
      _entry = null;
      return;
    }
    _entry?.markNeedsBuild();
  }
}

void showAppToast(BuildContext context, String message, {bool error = false}) {
  AppToasts.show(context, message, error: error);
}

class _ToastCard extends StatelessWidget {
  const _ToastCard({required this.item, required this.onClose});
  final _ToastItem item;
  final VoidCallback onClose;

  @override
  Widget build(BuildContext context) {
    final color = item.error ? danger : callGreen;
    return Material(
      color: Colors.white,
      elevation: 10,
      shadowColor: const Color(0x33071227),
      borderRadius: BorderRadius.circular(16),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(16),
        child: IntrinsicHeight(
          child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            ColoredBox(color: color, child: const SizedBox(width: 4)),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(10, 10, 4, 10),
                child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Container(
                    width: 32,
                    height: 32,
                    alignment: Alignment.center,
                    decoration: BoxDecoration(color: color.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(10)),
                    child: Icon(item.error ? Icons.error_rounded : Icons.check_rounded, color: color, size: 18),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Padding(
                      padding: const EdgeInsets.only(top: 6),
                      child: Text(item.message, style: const TextStyle(fontWeight: FontWeight.w700, height: 1.35, fontSize: 13)),
                    ),
                  ),
                  IconButton(
                    onPressed: onClose,
                    visualDensity: VisualDensity.compact,
                    icon: const Icon(Icons.close_rounded, size: 16, color: muted),
                  ),
                ]),
              ),
            ),
          ]),
        ),
      ),
    );
  }
}
