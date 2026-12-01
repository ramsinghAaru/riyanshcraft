import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../../domain/models/marketplace_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';

class HelpDeskScreen extends StatefulWidget {
  const HelpDeskScreen({super.key});

  @override
  State<HelpDeskScreen> createState() => _HelpDeskScreenState();
}

class _HelpDeskScreenState extends State<HelpDeskScreen> {
  List<CmsBlockItem> _faqs = const [];
  bool _loading = true;
  String _search = '';

  final _nameCtrl = TextEditingController();
  final _emailCtrl = TextEditingController();
  final _subjectCtrl = TextEditingController();
  final _messageCtrl = TextEditingController();
  bool _submitting = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_loading) _load();
  }

  @override
  void dispose() {
    _nameCtrl.dispose();
    _emailCtrl.dispose();
    _subjectCtrl.dispose();
    _messageCtrl.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final res = await AppScope.of(context).marketplaceRepo.fetchHelpDeskInfo();
      AppScope.of(context).setPlatform(res.platform);
      setState(() {
        _faqs = res.faqs;
        _loading = false;
      });
    } catch (_) {
      setState(() => _loading = false);
    }
  }

  Future<void> _submitTicket() async {
    final user = AppScope.of(context).user;
    setState(() => _submitting = true);
    try {
      final ticketNo = await AppScope.of(context).marketplaceRepo.submitHelpDeskTicket(
            guestName: user == null ? _nameCtrl.text : null,
            guestEmail: user == null ? _emailCtrl.text : null,
            category: 'General Inquiry',
            priority: 'normal',
            subject: _subjectCtrl.text,
            message: _messageCtrl.text,
          );
      _subjectCtrl.clear();
      _messageCtrl.clear();
      if (mounted) showAppSnack(context, 'Help Desk ticket $ticketNo created!');
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final user = AppScope.of(context).user;
    final q = _search.trim().toLowerCase();
    final filtered = _faqs
        .where((f) =>
            q.isEmpty ||
            f.title.toLowerCase().contains(q) ||
            f.content.toLowerCase().contains(q))
        .toList();

    return Scaffold(
      appBar: AppBar(title: const Text('Help Desk & FAQs')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(
            color: RiyanshTheme.forestGreen,
            child: Padding(
              padding: const EdgeInsets.all(18),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text(
                    'Customer & Vendor Knowledge Base',
                    style: TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.w700),
                  ),
                  const SizedBox(height: 6),
                  const Text(
                    'Search pricing, Free ₹0 shipping, 6 kg limit, ₹157 return deduction, KYC onboarding, and security FAQs.',
                    style: TextStyle(color: Color(0xFFB2CDBD), fontSize: 12),
                  ),
                  const SizedBox(height: 10),
                  TextButton(
                    style: TextButton.styleFrom(foregroundColor: RiyanshTheme.mintPill),
                    onPressed: () => context.push('/how-it-works'),
                    child: const Text('Read How It Works & Registration Process →'),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 12),
          TextField(
            onChanged: (v) => setState(() => _search = v),
            decoration: const InputDecoration(
              hintText: 'Search FAQs...',
              prefixIcon: Icon(Icons.search),
            ),
          ),
          const SizedBox(height: 12),
          if (_loading)
            const Center(child: CircularProgressIndicator())
          else
            ...filtered.map((faq) => Card(
                  margin: const EdgeInsets.only(bottom: 8),
                  child: ExpansionTile(
                    title: Text(faq.title, style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w600)),
                    children: [
                      Padding(
                        padding: const EdgeInsets.fromLTRB(16, 0, 16, 14),
                        child: Text(faq.content, style: const TextStyle(fontSize: 12.5, color: RiyanshTheme.textSecondary)),
                      ),
                    ],
                  ),
                )),
          const SizedBox(height: 16),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Submit Help Desk Ticket', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
                  const SizedBox(height: 10),
                  if (user == null) ...[
                    TextField(controller: _nameCtrl, decoration: const InputDecoration(labelText: 'Your Name *')),
                    const SizedBox(height: 8),
                    TextField(controller: _emailCtrl, decoration: const InputDecoration(labelText: 'Email Address *')),
                    const SizedBox(height: 8),
                  ],
                  TextField(controller: _subjectCtrl, decoration: const InputDecoration(labelText: 'Subject *')),
                  const SizedBox(height: 8),
                  TextField(controller: _messageCtrl, maxLines: 4, decoration: const InputDecoration(labelText: 'Message *')),
                  const SizedBox(height: 12),
                  SizedBox(
                    width: double.infinity,
                    child: ElevatedButton(
                      onPressed: _submitting ? null : _submitTicket,
                      child: Text(_submitting ? 'Sending...' : 'Submit Ticket →'),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
