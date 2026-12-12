import 'package:flutter/material.dart';

class AddressLinesFields extends StatefulWidget {
  const AddressLinesFields({
    super.key,
    required this.line1Controller,
    required this.line2Controller,
    this.limit = 100,
    this.requiredLine1 = true,
  });

  final TextEditingController line1Controller;
  final TextEditingController line2Controller;
  final int limit;
  final bool requiredLine1;

  @override
  State<AddressLinesFields> createState() => _AddressLinesFieldsState();

  /// Normalizes a potentially long address_line_1 across Line 1 and Line 2.
  static ({String line1, String? line2}) normalize(
    String rawLine1,
    String? rawLine2, {
    int limit = 100,
  }) {
    final clean1 = rawLine1.replaceAll(RegExp(r'\s+'), ' ').trim();
    final clean2 = (rawLine2 ?? '').replaceAll(RegExp(r'\s+'), ' ').trim();
    if (clean1.length <= limit) {
      final l2 = clean2.isEmpty
          ? null
          : (clean2.length > limit ? clean2.substring(0, limit) : clean2);
      return (line1: clean1, line2: l2);
    }

    final head = clean1.substring(0, limit);
    final commaIdx = head.lastIndexOf(',');
    final spaceIdx = head.lastIndexOf(' ');
    final splitAt = commaIdx >= 35
        ? commaIdx
        : (spaceIdx >= 35 ? spaceIdx : limit);

    final part1 = clean1.substring(0, splitAt).replaceFirst(RegExp(r'[,\s]+$'), '');
    final overflow = clean1.substring(splitAt).replaceFirst(RegExp(r'^[,\s]+'), '');
    final merged2 = [overflow, clean2].where((s) => s.isNotEmpty).join(', ');
    final capped2 = merged2.isEmpty
        ? null
        : (merged2.length > limit ? merged2.substring(0, limit) : merged2);

    return (
      line1: part1.length > limit ? part1.substring(0, limit) : part1,
      line2: capped2,
    );
  }
}

class _AddressLinesFieldsState extends State<AddressLinesFields> {
  bool _didAutoSplit = false;

  void _onLine1Changed(String value) {
    if (value.length > widget.limit) {
      final split = AddressLinesFields.normalize(
        value,
        widget.line2Controller.text,
        limit: widget.limit,
      );
      widget.line1Controller.value = TextEditingValue(
        text: split.line1,
        selection: TextSelection.collapsed(offset: split.line1.length),
      );
      if (split.line2 != null) {
        widget.line2Controller.value = TextEditingValue(
          text: split.line2!,
          selection: TextSelection.collapsed(offset: split.line2!.length),
        );
      }
      setState(() => _didAutoSplit = true);
      return;
    }
    setState(() => _didAutoSplit = false);
  }

  @override
  Widget build(BuildContext context) {
    final l1Len = widget.line1Controller.text.length;
    final l2Len = widget.line2Controller.text.length;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        TextField(
          controller: widget.line1Controller,
          maxLength: widget.limit * 2,
          onChanged: _onLine1Changed,
          decoration: InputDecoration(
            labelText: widget.requiredLine1
                ? 'Address Line 1 * (max ${widget.limit})'
                : 'Address Line 1 (Optional, max ${widget.limit})',
            hintText: 'House / Flat / Building / Street',
            counterText: '$l1Len/${widget.limit}',
            helperText: _didAutoSplit
                ? 'Long address auto-split into Address Line 2'
                : 'Overflow over ${widget.limit} chars moves to Address Line 2',
            helperStyle: TextStyle(
              fontSize: 10,
              color: _didAutoSplit ? const Color(0xFF2E4F3E) : Colors.black54,
            ),
          ),
        ),
        const SizedBox(height: 8),
        TextField(
          controller: widget.line2Controller,
          maxLength: widget.limit,
          onChanged: (_) => setState(() {}),
          decoration: InputDecoration(
            labelText: 'Address Line 2 (Landmark / Area, max ${widget.limit})',
            hintText: 'Locality, Landmark, Floor (Optional)',
            counterText: '$l2Len/${widget.limit}',
          ),
        ),
      ],
    );
  }
}
