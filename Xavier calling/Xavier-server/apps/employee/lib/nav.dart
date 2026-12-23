import 'package:flutter/material.dart';

class DeskNav extends InheritedWidget {
  const DeskNav({
    super.key,
    required this.index,
    required this.select,
    required this.leadsFilter,
    required this.setLeadsFilter,
    required super.child,
  });

  final int index;
  final ValueChanged<int> select;
  final String leadsFilter;
  final ValueChanged<String> setLeadsFilter;

  static DeskNav of(BuildContext context) {
    final nav = context.dependOnInheritedWidgetOfExactType<DeskNav>();
    assert(nav != null, 'DeskNav missing');
    return nav!;
  }

  @override
  bool updateShouldNotify(DeskNav oldWidget) => index != oldWidget.index || leadsFilter != oldWidget.leadsFilter;
}
