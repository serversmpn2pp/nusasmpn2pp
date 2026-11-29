import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:nusa/core/theme/app_theme.dart';
import 'package:nusa/features/student_attendance_recap/domain/student_attendance_recap.dart';
import 'package:nusa/shared/widgets/nusa_form_widgets.dart';
import 'package:nusa/shared/domain/manual_attendance.dart';

class StudentAttendanceDetailSheet extends StatelessWidget {
  const StudentAttendanceDetailSheet({required this.future, super.key});
  final Future<StudentAttendanceDetail> future;

  @override
  Widget build(BuildContext context) => FutureBuilder<StudentAttendanceDetail>(
    future: future,
    builder: (context, snapshot) {
      if (snapshot.connectionState != ConnectionState.done) {
        return const SizedBox(
          height: 280,
          child: Center(child: CircularProgressIndicator()),
        );
      }
      if (snapshot.hasError || snapshot.data == null) {
        return SizedBox(
          height: 280,
          child: Center(
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: Text(
                'Detail presensi belum dapat dimuat.',
                textAlign: TextAlign.center,
              ),
            ),
          ),
        );
      }
      final detail = snapshot.data!;
      final item = detail.record;
      final color = attendanceStatusColor(item.status);
      return DraggableScrollableSheet(
        expand: false,
        initialChildSize: .78,
        minChildSize: .48,
        maxChildSize: .94,
        builder: (context, controller) => Padding(
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 20),
          child: Column(
            children: [
              Container(
                width: 42,
                height: 4,
                decoration: BoxDecoration(
                  color: NusaColors.outline,
                  borderRadius: BorderRadius.circular(10),
                ),
              ),
              const SizedBox(height: 14),
              Row(
                children: [
                  CircleAvatar(
                    radius: 25,
                    backgroundColor: NusaColors.surfaceBlue,
                    backgroundImage: item.photoUrl == null
                        ? null
                        : NetworkImage(item.photoUrl!),
                    child: item.photoUrl == null
                        ? Text(
                            item.initials,
                            style: const TextStyle(
                              fontWeight: FontWeight.w800,
                              color: NusaColors.primary,
                            ),
                          )
                        : null,
                  ),
                  const SizedBox(width: 11),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          item.name,
                          style: const TextStyle(
                            fontSize: 17,
                            fontWeight: FontWeight.w800,
                          ),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                        Text(
                          '${item.className} · ${detail.dateLabel}',
                          style: const TextStyle(
                            fontSize: 11,
                            color: NusaColors.textSecondary,
                          ),
                        ),
                      ],
                    ),
                  ),
                  Container(
                    constraints: const BoxConstraints(maxWidth: 92),
                    padding: const EdgeInsets.symmetric(
                      horizontal: 9,
                      vertical: 6,
                    ),
                    decoration: BoxDecoration(
                      color: color.withValues(alpha: .1),
                      borderRadius: BorderRadius.circular(20),
                    ),
                    child: Text(
                      item.statusLabel,
                      textAlign: TextAlign.center,
                      style: TextStyle(
                        color: color,
                        fontSize: 10,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 14),
              Expanded(
                child: ListView(
                  controller: controller,
                  children: [
                    _AttendanceDetailCard(detail: detail),
                    const SizedBox(height: 14),
                    const Text(
                      'Riwayat perubahan',
                      style: TextStyle(
                        fontWeight: FontWeight.w800,
                        fontSize: 15,
                      ),
                    ),
                    const SizedBox(height: 8),
                    if (detail.history.isEmpty)
                      const _InfoBox(
                        icon: Icons.history_toggle_off_rounded,
                        text: 'Belum ada riwayat koreksi pada tanggal ini.',
                      )
                    else
                      ...detail.history.map(
                        (history) => _HistoryCard(history: history),
                      ),
                    if (!detail.correction.allowed &&
                        detail.correction.reason != null) ...[
                      const SizedBox(height: 10),
                      _InfoBox(
                        icon: Icons.lock_outline_rounded,
                        text: detail.correction.reason!,
                      ),
                    ],
                  ],
                ),
              ),
              if (detail.correction.allowed) ...[
                const SizedBox(height: 12),
                NusaPrimaryButton(
                  label: item.scanNeedsReview
                      ? 'Verifikasi Scan'
                      : 'Koreksi Presensi',
                  onPressed: () => Navigator.pop(context, detail),
                ),
              ],
            ],
          ),
        ),
      );
    },
  );
}

class _AttendanceDetailCard extends StatelessWidget {
  const _AttendanceDetailCard({required this.detail});
  final StudentAttendanceDetail detail;
  @override
  Widget build(BuildContext context) {
    final item = detail.record;
    final showStatusSource =
        item.checkInTime == null &&
        item.checkOutTime == null &&
        const {
          'otomatis',
          'pengecualian',
          'manual',
          'guru_piket',
          'penugasan_sekolah',
        }.contains(item.source);
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: NusaColors.surfaceBlue,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: NusaColors.outline),
      ),
      child: Column(
        children: [
          _DetailRow(
            label: item.manualWithoutTime ? 'Status datang' : 'Jam masuk',
            value: item.checkInDisplay,
          ),
          _DetailRow(label: 'Jam pulang', value: item.checkOutDisplay),
          if (item.scanNeedsReview)
            const _DetailRow(
              label: 'Scan bermasalah',
              value: 'Perlu verifikasi',
            ),
          if (item.manualReason == 'gangguan_scan_terverifikasi')
            const _DetailRow(
              label: 'Scan bermasalah',
              value: 'Gangguan terkonfirmasi',
            ),
          if (showStatusSource)
            _DetailRow(label: 'Dasar status', value: item.sourceLabel),
          _DetailRow(label: 'Keterlambatan', value: item.lateDurationLabel),
          _DetailRow(
            label: 'Pulang cepat',
            value: item.earlyLeaveMinutes > 0
                ? '${item.earlyLeaveMinutes} menit'
                : '-',
          ),
          _DetailRow(
            label: 'Jadwal resmi',
            value: detail.scheduleAvailable
                ? '${detail.officialCheckIn ?? '-'}–${detail.officialCheckOut ?? '-'}'
                : 'Tidak tersedia',
            last: item.notes == null && item.manualSanctionNote == null,
          ),
          if (item.notes != null)
            _DetailRow(
              label: 'Catatan',
              value: item.notes!,
              last: item.manualSanctionNote == null,
            ),
          if (item.manualSanctionNote != null)
            _DetailRow(
              label: 'Hadir manual',
              value: item.manualSanctionNote!,
              last: true,
            ),
        ],
      ),
    );
  }
}

class _DetailRow extends StatelessWidget {
  const _DetailRow({
    required this.label,
    required this.value,
    this.last = false,
  });
  final String label;
  final String value;
  final bool last;
  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(vertical: 7),
    decoration: BoxDecoration(
      border: last
          ? null
          : const Border(bottom: BorderSide(color: NusaColors.outline)),
    ),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SizedBox(
          width: 105,
          child: Text(
            label,
            style: const TextStyle(
              fontSize: 11,
              color: NusaColors.textSecondary,
            ),
          ),
        ),
        Expanded(
          child: Text(
            value,
            style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700),
          ),
        ),
      ],
    ),
  );
}

class _HistoryCard extends StatelessWidget {
  const _HistoryCard({required this.history});
  final AttendanceHistoryEntry history;
  @override
  Widget build(BuildContext context) {
    final localizations = MaterialLocalizations.of(context);
    final localTime = history.createdAt?.toLocal();
    final waktu =
        history.createdAtLabel ??
        (localTime == null
            ? null
            : '${localizations.formatCompactDate(localTime)}, '
                  '${localizations.formatTimeOfDay(TimeOfDay.fromDateTime(localTime), alwaysUse24HourFormat: true)}');

    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: NusaColors.outline),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            width: 34,
            height: 34,
            decoration: BoxDecoration(
              color: NusaColors.primary.withValues(alpha: .08),
              borderRadius: BorderRadius.circular(11),
            ),
            child: const Icon(
              Icons.history_rounded,
              size: 18,
              color: NusaColors.primary,
            ),
          ),
          const SizedBox(width: 9),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  '${_statusLabel(history.beforeStatus)} → ${_statusLabel(history.afterStatus)}',
                  style: const TextStyle(
                    fontWeight: FontWeight.w800,
                    fontSize: 12,
                  ),
                ),
                Text(
                  '${history.sourceLabel} · ${history.createdBy ?? 'Akun tidak tercatat'}',
                  style: const TextStyle(
                    fontSize: 11,
                    color: NusaColors.textSecondary,
                  ),
                ),
                if (waktu != null)
                  Text(
                    waktu,
                    style: const TextStyle(
                      fontSize: 11,
                      color: NusaColors.textSecondary,
                    ),
                  ),
                if (history.notes?.isNotEmpty == true)
                  Padding(
                    padding: const EdgeInsets.only(top: 4),
                    child: Text(
                      history.notes!,
                      style: const TextStyle(fontSize: 11),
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

class _InfoBox extends StatelessWidget {
  const _InfoBox({required this.icon, required this.text});
  final IconData icon;
  final String text;
  @override
  Widget build(BuildContext context) => Container(
    width: double.infinity,
    padding: const EdgeInsets.all(12),
    decoration: BoxDecoration(
      color: NusaColors.surfaceBlue,
      borderRadius: BorderRadius.circular(14),
      border: Border.all(color: NusaColors.outline),
    ),
    child: Row(
      children: [
        Icon(icon, size: 20, color: NusaColors.textSecondary),
        const SizedBox(width: 9),
        Expanded(
          child: Text(
            text,
            style: const TextStyle(
              fontSize: 11,
              color: NusaColors.textSecondary,
              height: 1.35,
            ),
          ),
        ),
      ],
    ),
  );
}

class StudentAttendanceCorrectionSheet extends StatefulWidget {
  const StudentAttendanceCorrectionSheet({required this.detail, super.key});
  final StudentAttendanceDetail detail;
  @override
  State<StudentAttendanceCorrectionSheet> createState() =>
      _StudentAttendanceCorrectionSheetState();
}

class _StudentAttendanceCorrectionSheetState
    extends State<StudentAttendanceCorrectionSheet> {
  String? _status;
  late String _manualReason;
  String? _scanReviewResult;
  String? _manualCheckInStatus;
  bool get _present => _status == 'hadir';
  bool get _verifying => widget.detail.record.scanNeedsReview;
  bool get _hasEvidence => widget.detail.scanEvidenceTime != null;
  bool get _onAssignment =>
      widget.detail.record.checkInStatus == 'tugas_sekolah';
  bool get _regularManual =>
      !_verifying &&
      _present &&
      !_onAssignment &&
      !widget.detail.record.hasScannerEntry &&
      widget.detail.record.manualReason != 'gangguan_scan_terverifikasi';
  bool get _withoutCard =>
      _present &&
      (_verifying
          ? ManualAttendanceRule.reasons.containsKey(_scanReviewResult)
          : _regularManual && _manualReason != ManualAttendanceRule.scanIssue);
  bool get _noteOptional =>
      _regularManual &&
      ManualAttendanceRule.reasons.containsKey(_manualReason) &&
      widget.detail.manualRule.noteOptionalWithoutCard;
  bool get _offerIssueOnly =>
      !_verifying &&
      widget.detail.canVerifyScan &&
      widget.detail.manualRule.supportsScanIssue &&
      widget.detail.record.hasScannerEntry &&
      widget.detail.record.checkInSourceLabel != 'Scanner' &&
      widget.detail.record.manualReason == null;
  late final TextEditingController _checkIn;
  late final TextEditingController _checkOut;
  late final TextEditingController _notes;
  @override
  void initState() {
    super.initState();
    final current = widget.detail.record;
    _manualReason =
        ManualAttendanceRule.reasons.containsKey(current.manualReason)
        ? current.manualReason!
        : '';
    if (current.manualWithoutTime) {
      _manualCheckInStatus = current.checkInStatus;
    }
    _status = const {'hadir', 'izin', 'sakit', 'alfa'}.contains(current.status)
        ? current.status
        : null;
    _checkIn = TextEditingController(text: current.checkInTime);
    _checkOut = TextEditingController(text: current.checkOutTime);
    _notes = TextEditingController(text: _verifying ? null : current.notes);
  }

  @override
  void dispose() {
    _checkIn.dispose();
    _checkOut.dispose();
    _notes.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.viewInsetsOf(context).bottom;
    return Padding(
      padding: EdgeInsets.fromLTRB(20, 16, 20, bottom + 20),
      child: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              _verifying ? 'Verifikasi Scan Masuk' : 'Koreksi Presensi',
              style: Theme.of(context).textTheme.titleLarge
                  ?.copyWith(fontWeight: FontWeight.w800),
            ),
            const SizedBox(height: 4),
            Text(
              '${widget.detail.record.name} · ${widget.detail.dateLabel}',
              style: const TextStyle(
                color: NusaColors.textSecondary,
                fontSize: 11,
              ),
            ),
            const SizedBox(height: 16),
            if (_verifying) ...[
              NusaDropdownField<String>(
                fieldKey: const Key('attendance-scan-review-result'),
                value: _scanReviewResult,
                options: [
                  if (_hasEvidence)
                    const NusaDropdownOption(
                      value: 'scan_ditemukan',
                      label: 'Scan masuk ditemukan',
                    ),
                  const NusaDropdownOption(
                    value: 'gangguan_terkonfirmasi',
                    label: 'Gangguan scan terkonfirmasi',
                  ),
                  if (!_hasEvidence) ...const [
                    NusaDropdownOption(
                      value: 'tidak_membawa_kartu',
                      label: 'Terkonfirmasi tidak membawa kartu',
                    ),
                    NusaDropdownOption(
                      value: 'kartu_hilang',
                      label: 'Terkonfirmasi kartu hilang',
                    ),
                  ],
                ],
                decoration: const InputDecoration(
                  labelText: 'Hasil verifikasi',
                ),
                onChanged: (value) => setState(() {
                  _scanReviewResult = value;
                  _checkIn.text = value == 'scan_ditemukan'
                      ? widget.detail.scanEvidenceTime!
                      : widget.detail.record.checkInTime ?? '';
                }),
              ),
              const SizedBox(height: 8),
              _InfoBox(
                icon: Icons.fact_check_outlined,
                text: _hasEvidence
                    ? 'Log scan masuk berhasil: ${widget.detail.scanEvidenceTime} WIB.'
                    : 'Tidak ditemukan log scan masuk yang berhasil.',
              ),
            ] else
              NusaDropdownField<String>(
                fieldKey: const Key('attendance-correction-status'),
                value: _status,
                options: const [
                  NusaDropdownOption(value: 'hadir', label: 'Hadir'),
                  NusaDropdownOption(value: 'izin', label: 'Izin'),
                  NusaDropdownOption(value: 'sakit', label: 'Sakit'),
                  NusaDropdownOption(value: 'alfa', label: 'Alfa'),
                ],
                decoration: const InputDecoration(
                  labelText: 'Status kehadiran',
                  prefixIcon: Icon(Icons.fact_check_outlined),
                ),
                onChanged: (value) => setState(() {
                  _status = value;
                  if (value != 'hadir') {
                    _checkIn.clear();
                    _checkOut.clear();
                  }
                }),
              ),
            if (_regularManual || (_present && _offerIssueOnly)) ...[
              const SizedBox(height: 12),
              NusaDropdownField<String>(
                fieldKey: const Key('attendance-correction-manual-reason'),
                value: _manualReason.isEmpty && !_offerIssueOnly
                    ? null
                    : _manualReason,
                options: _offerIssueOnly
                    ? const [
                        NusaDropdownOption(value: '', label: 'Tidak ada'),
                        NusaDropdownOption(
                          value: ManualAttendanceRule.scanIssue,
                          label: 'Scan bermasalah',
                        ),
                      ]
                    : widget.detail.manualRule.availableReasons.entries
                          .where(
                            (entry) =>
                                entry.key != ManualAttendanceRule.scanIssue ||
                                widget.detail.canVerifyScan ||
                                widget.detail.record.manualSanctionNote == null,
                          )
                          .map(
                            (entry) => NusaDropdownOption(
                              value: entry.key,
                              label: entry.value,
                            ),
                          )
                          .toList(),
                decoration: const InputDecoration(
                  labelText: 'Alasan hadir tanpa scan kartu',
                ),
                onChanged: (value) =>
                    setState(() => _manualReason = value ?? _manualReason),
              ),
              const SizedBox(height: 8),
              if (_manualReason.isNotEmpty &&
                  (!_offerIssueOnly ||
                      _manualReason == ManualAttendanceRule.scanIssue))
                _InfoBox(
                  icon: Icons.info_outline,
                  text: _manualReason == ManualAttendanceRule.scanIssue
                      ? ManualAttendanceRule.pendingExplanation
                      : widget.detail.manualRule.explanationForArrival(
                          _manualCheckInStatus,
                          savedRule:
                              widget.detail.record.manualSanctionNote != null,
                        ),
                ),
            ],
            if (_present) ...[
              const SizedBox(height: 12),
              if (_withoutCard)
                NusaDropdownField<String>(
                  fieldKey: const Key('attendance-correction-entry-status'),
                  value: _manualCheckInStatus,
                  options: ManualAttendanceRule.arrivalStatuses.entries
                      .map(
                        (entry) => NusaDropdownOption(
                          value: entry.key,
                          label: entry.value,
                        ),
                      )
                      .toList(),
                  decoration: const InputDecoration(labelText: 'Status datang'),
                  onChanged: (value) =>
                      setState(() => _manualCheckInStatus = value),
                ),
              if (_withoutCard) const SizedBox(height: 10),
              Row(
                children: [
                  if (!_withoutCard) ...[
                    Expanded(
                      child: _TimeField(
                        label: 'Jam masuk',
                        controller: _checkIn,
                        onTap: _scanReviewResult == 'scan_ditemukan'
                            ? null
                            : () => _pickTime(_checkIn),
                      ),
                    ),
                    const SizedBox(width: 9),
                  ],
                  Expanded(
                    child: _TimeField(
                      label: 'Jam pulang',
                      controller: _checkOut,
                      onTap: _verifying ? null : () => _pickTime(_checkOut),
                    ),
                  ),
                ],
              ),
            ],
            const SizedBox(height: 12),
            TextField(
              key: const Key('attendance-correction-notes'),
              controller: _notes,
              minLines: 3,
              maxLines: 5,
              decoration: InputDecoration(
                labelText: _verifying
                    ? 'Dasar verifikasi'
                    : (_noteOptional ? 'Catatan (opsional)' : 'Alasan koreksi'),
              ),
            ),
            const SizedBox(height: 18),
            NusaPrimaryButton(
              label: _verifying ? 'Simpan Hasil Verifikasi' : 'Simpan Koreksi',
              onPressed: _submit,
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _pickTime(TextEditingController controller) async {
    final initial = _parseTime(controller.text) ?? TimeOfDay.now();
    final value = await showTimePicker(context: context, initialTime: initial);
    if (value != null) {
      controller.text =
          '${value.hour.toString().padLeft(2, '0')}:${value.minute.toString().padLeft(2, '0')}';
    }
  }

  void _submit() {
    if (_verifying && _scanReviewResult == null) {
      _message('Pilih hasil verifikasi.');
      return;
    }
    if (_status == null) {
      _message('Pilih status kehadiran.');
      return;
    }
    if (_regularManual && _manualReason.isEmpty) {
      _message('Pilih alasan hadir tanpa scan.');
      return;
    }
    if (_withoutCard && !widget.detail.manualRule.supportsArrivalStatus) {
      _message(ManualAttendanceRule.serverUpdateNeeded);
      return;
    }
    if (_withoutCard && _manualCheckInStatus == null) {
      _message('Pilih status datang.');
      return;
    }
    if (_present && !_withoutCard && !_onAssignment && _checkIn.text.isEmpty) {
      _message('Jam masuk wajib diisi untuk status hadir.');
      return;
    }
    if (!_noteOptional && _notes.text.trim().length < 3) {
      _message('Alasan koreksi minimal 3 karakter.');
      return;
    }
    Navigator.pop(
      context,
      AttendanceCorrectionValue(
        status: _status!,
        checkInTime: _withoutCard || _checkIn.text.isEmpty
            ? null
            : _checkIn.text,
        manualCheckInStatus: _withoutCard ? _manualCheckInStatus : null,
        checkOutTime: _checkOut.text.isEmpty ? null : _checkOut.text,
        notes: _notes.text.trim(),
        scanReviewResult: _scanReviewResult,
        manualReason:
            _present &&
                _manualReason.isNotEmpty &&
                (_offerIssueOnly || _regularManual)
            ? _manualReason
            : null,
      ),
    );
  }

  void _message(String value) =>
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(value)));
}

class _TimeField extends StatelessWidget {
  const _TimeField({
    required this.label,
    required this.controller,
    required this.onTap,
  });
  final String label;
  final TextEditingController controller;
  final VoidCallback? onTap;
  @override
  Widget build(BuildContext context) => TextField(
    controller: controller,
    readOnly: true,
    onTap: onTap,
    decoration: InputDecoration(
      labelText: label,
      prefixIcon: const Icon(Icons.schedule_rounded),
      suffixIcon: controller.text.isEmpty
          ? null
          : IconButton(
              onPressed: controller.clear,
              icon: const Icon(Icons.close_rounded),
            ),
    ),
  );
}

TimeOfDay? _parseTime(String value) {
  final parts = value.split(':');
  if (parts.length < 2) return null;
  final hour = int.tryParse(parts[0]);
  final minute = int.tryParse(parts[1]);
  return hour == null || minute == null
      ? null
      : TimeOfDay(hour: hour, minute: minute);
}

String _statusLabel(String? status) => switch (status) {
  'hadir' => 'Hadir',
  'izin' => 'Izin',
  'sakit' => 'Sakit',
  'alfa' => 'Alfa',
  null => 'Belum tercatat',
  _ => status,
};
Color attendanceStatusColor(String status) => switch (status) {
  'hadir' => NusaColors.success,
  'izin' => const Color(0xFF7A56B3),
  'sakit' => const Color(0xFFD97706),
  'alfa' => const Color(0xFFB42318),
  _ => NusaColors.textSecondary,
};

class StudentAttendanceWhatsAppSheet extends StatefulWidget {
  const StudentAttendanceWhatsAppSheet({required this.data, super.key});
  final StudentAttendanceWhatsAppMessage data;

  @override
  State<StudentAttendanceWhatsAppSheet> createState() =>
      _StudentAttendanceWhatsAppSheetState();
}

class _StudentAttendanceWhatsAppSheetState
    extends State<StudentAttendanceWhatsAppSheet> {
  bool _copied = false;

  @override
  Widget build(BuildContext context) => DraggableScrollableSheet(
    expand: false,
    initialChildSize: .82,
    minChildSize: .55,
    maxChildSize: .95,
    builder: (context, controller) => Padding(
      padding: const EdgeInsets.fromLTRB(18, 10, 18, 18),
      child: Column(
        children: [
          Container(
            width: 42,
            height: 4,
            decoration: BoxDecoration(
              color: NusaColors.outline,
              borderRadius: BorderRadius.circular(10),
            ),
          ),
          const SizedBox(height: 14),
          Row(
            children: [
              Container(
                width: 42,
                height: 42,
                decoration: BoxDecoration(
                  color: NusaColors.success.withValues(alpha: .1),
                  borderRadius: BorderRadius.circular(13),
                ),
                child: const Icon(
                  Icons.forum_rounded,
                  color: NusaColors.success,
                ),
              ),
              const SizedBox(width: 11),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'Pesan WA Grup Orang Tua',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        fontWeight: FontWeight.w800,
                        fontSize: 16,
                      ),
                    ),
                    Text(
                      '${widget.data.dateLabel} · ${widget.data.scope}',
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: NusaColors.textSecondary,
                        fontSize: 10.5,
                      ),
                    ),
                  ],
                ),
              ),
              IconButton(
                tooltip: 'Tutup',
                onPressed: () => Navigator.pop(context),
                icon: const Icon(Icons.close_rounded),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(10),
            decoration: BoxDecoration(
              color: NusaColors.surfaceBlue,
              borderRadius: BorderRadius.circular(12),
            ),
            child: Text(
              '${widget.data.studentCount} siswa · Pesan siap ditempel ke grup WhatsApp orang tua.',
              style: const TextStyle(
                color: NusaColors.primary,
                fontSize: 10.5,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
          const SizedBox(height: 10),
          Expanded(
            child: Container(
              width: double.infinity,
              padding: const EdgeInsets.all(13),
              decoration: BoxDecoration(
                color: const Color(0xFFF8FAFC),
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: NusaColors.outline),
              ),
              child: SingleChildScrollView(
                controller: controller,
                child: SelectableText(
                  widget.data.message,
                  key: const Key('attendance-whatsapp-message'),
                  style: const TextStyle(fontSize: 12.5, height: 1.48),
                ),
              ),
            ),
          ),
          const SizedBox(height: 12),
          NusaPrimaryButton(
            key: const Key('attendance-whatsapp-copy'),
            label: _copied ? 'Pesan Berhasil Disalin' : 'Salin Pesan',
            onPressed: _copy,
          ),
        ],
      ),
    ),
  );

  Future<void> _copy() async {
    await Clipboard.setData(ClipboardData(text: widget.data.message));
    if (!mounted) return;
    setState(() => _copied = true);
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(const SnackBar(content: Text('Pesan berhasil disalin.')));
  }
}
