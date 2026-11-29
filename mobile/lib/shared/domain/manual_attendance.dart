class ManualAttendanceRule {
  const ManualAttendanceRule({
    this.points = 15,
    this.latePoints,
    this.noteOptionalWithoutCard = false,
    this.violationName,
    this.supportsScanIssue = false,
    this.supportsArrivalStatus = true,
  });

  factory ManualAttendanceRule.fromJson(Object? value) {
    final json = value is Map ? value : const {};
    return ManualAttendanceRule(
      points: (json['poin'] as num?)?.toInt() ?? 15,
      latePoints: (json['poin_terlambat'] as num?)?.toInt(),
      noteOptionalWithoutCard: json['catatan_tanpa_kartu_opsional'] == true,
      supportsArrivalStatus: json['pilih_status_masuk'] == true,
      supportsScanIssue:
          json['alasan'] is List &&
          (json['alasan'] as List).any(
            (item) => item is Map && item['kode'] == scanIssue,
          ),
      violationName: json['pelanggaran'] is Map
          ? json['pelanggaran']['nama'] as String?
          : null,
    );
  }

  static const reasons = {
    'tidak_membawa_kartu': 'Tidak membawa kartu pelajar',
    'kartu_hilang': 'Kartu pelajar hilang',
  };
  static const arrivalStatuses = {
    'tepat_waktu': 'Hadir tepat waktu',
    'terlambat': 'Hadir terlambat',
  };

  static const scanIssue = 'scan_bermasalah';
  static const pendingExplanation = 'Hadir · Perlu verifikasi. Poin ditahan.';
  static const serverUpdateNeeded =
      'Server NUSA perlu diperbarui untuk menyimpan status datang tanpa jam.';

  Map<String, String> get availableReasons => {
    ...reasons,
    if (supportsScanIssue) scanIssue: 'Scan bermasalah',
  };

  final int points;
  final int? latePoints;
  final bool noteOptionalWithoutCard;
  final String? violationName;
  final bool supportsScanIssue;
  final bool supportsArrivalStatus;

  String explanationForArrival(String? status, {bool savedRule = false}) {
    if (savedRule && latePoints != null) {
      return 'Poin mengikuti aturan yang tersimpan untuk presensi ini.';
    }
    return switch (status) {
      _ when latePoints == null =>
        'Aturan tanpa kartu: $points poin${violationName == null ? '' : ' ($violationName)'}.',
      'tepat_waktu' => 'Hadir tepat waktu: $points poin tanpa kartu.',
      'terlambat' =>
        'Hadir terlambat: $latePoints poin sesuai aturan keterlambatan.',
      _ => 'Tepat waktu: $points poin. Terlambat: $latePoints poin.',
    };
  }
}
