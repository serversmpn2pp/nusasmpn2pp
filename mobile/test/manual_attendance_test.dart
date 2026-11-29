import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:nusa/core/theme/app_theme.dart';
import 'package:nusa/features/my_attendance/domain/my_attendance.dart';
import 'package:nusa/features/student_attendance_recap/data/student_attendance_recap_remote_data_source.dart';
import 'package:nusa/features/student_attendance_recap/domain/student_attendance_recap.dart';
import 'package:nusa/features/student_attendance_recap/presentation/widgets/student_attendance_recap_sheets.dart';
import 'package:nusa/features/teacher_duty/data/teacher_duty_remote_data_source.dart';
import 'package:nusa/shared/domain/manual_attendance.dart';

void main() {
  test('aturan dari server dan keterangan sanksi dibaca tanpa menimpa catatan petugas', () {
    final detail = StudentAttendanceDetail.fromJson({
      'aturan_hadir_manual': {'pilih_status_masuk': true, 'poin': 20},
      'item': {
        'presensi': {
          'sumber': 'scan',
          'ada_scan_masuk': false,
          'alasan_hadir_manual': 'kartu_hilang',
          'keterangan_sanksi_manual': 'Kartu hilang; 20 poin.',
          'catatan': 'Dikonfirmasi petugas.',
        },
      },
    });
    expect(detail.manualRule.points, 20);
    expect(detail.manualRule.noteOptionalWithoutCard, isFalse);
    expect(detail.manualRule.supportsArrivalStatus, isTrue);
    expect(
      ManualAttendanceRule.fromJson({'menit_minimal': 5}).supportsArrivalStatus,
      isFalse,
    );
    expect(detail.record.hasScannerEntry, isFalse);
    expect(detail.record.manualReason, 'kartu_hilang');
    expect(detail.record.notes, 'Dikonfirmasi petugas.');
    expect(detail.record.manualSanctionNote, 'Kartu hilang; 20 poin.');
    expect(
      MyAttendanceToday.fromJson({
        'keterangan_sanksi_manual': 'Kartu hilang; 20 poin.',
      }).manualSanctionNote,
      'Kartu hilang; 20 poin.',
    );
  });

  test(
    'API mobile mengirim alasan untuk Hadir dan mengabaikannya untuk Sakit',
    () async {
      final requests = <RequestOptions>[];
      final dio = Dio(BaseOptions(baseUrl: 'https://example.test/api/v1/'));
      addTearDown(dio.close);
      dio.interceptors.add(
        InterceptorsWrapper(
          onRequest: (options, handler) {
            requests.add(options);
            handler.resolve(
              Response<dynamic>(
                requestOptions: options,
                statusCode: 200,
                data: <String, dynamic>{},
              ),
            );
          },
        ),
      );
      await TeacherDutyRemoteDataSource(dio).recordAttendance(
        classMemberId: 1,
        status: 'hadir',
        notes: 'Dikonfirmasi.',
        manualReason: 'kartu_hilang',
        manualCheckInStatus: 'terlambat',
      );
      await TeacherDutyRemoteDataSource(dio).recordAttendance(
        classMemberId: 1,
        status: 'sakit',
        notes: 'Surat sakit.',
        manualReason: 'kartu_hilang',
      );
      final recap = DioStudentAttendanceRecapRemoteDataSource(dio);
      await recap.correct(
        classMemberId: 1,
        date: '2026-11-05',
        value: const AttendanceCorrectionValue(
          status: 'hadir',
          notes: 'Dikonfirmasi.',
          manualCheckInStatus: 'tepat_waktu',
          manualReason: 'tidak_membawa_kartu',
        ),
      );
      await recap.correct(
        classMemberId: 1,
        date: '2026-11-05',
        value: const AttendanceCorrectionValue(
          status: 'izin',
          notes: 'Surat izin.',
          manualReason: 'kartu_hilang',
        ),
      );
      expect((requests[0].data as Map)['alasan_hadir_manual'], 'kartu_hilang');
      expect((requests[0].data as Map)['status_masuk_manual'], 'terlambat');
      expect((requests[0].data as Map).containsKey('jam_masuk'), isFalse);
      expect(
        (requests[1].data as Map).containsKey('alasan_hadir_manual'),
        isFalse,
      );
      expect(
        (requests[2].data as Map)['alasan_hadir_manual'],
        'tidak_membawa_kartu',
      );
      expect((requests[2].data as Map)['status_masuk_manual'], 'tepat_waktu');
      expect((requests[2].data as Map)['jam_masuk'], isNull);
      expect(
        (requests[3].data as Map).containsKey('alasan_hadir_manual'),
        isFalse,
      );
      for (final request in requests) {
        expect(
          (request.data as Map).containsKey('sanksi_manual_menit'),
          isFalse,
        );
        expect(
          (request.data as Map).containsKey('poin_keterlambatan_terhitung'),
          isFalse,
        );
      }
    },
  );

  testWidgets(
    'koreksi tanpa scan menampilkan dua aturan dan dapat disimpan tanpa catatan',
    (tester) async {
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      AttendanceCorrectionValue? result;
      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light,
          home: Scaffold(
            body: Builder(
              builder: (context) => TextButton(
                onPressed: () async {
                  result =
                      await showModalBottomSheet<AttendanceCorrectionValue>(
                        context: context,
                        isScrollControlled: true,
                        builder: (_) => StudentAttendanceCorrectionSheet(
                          detail: StudentAttendanceDetail.fromJson({
                            'tanggal': '2026-11-05',
                            'tanggal_label': 'Kamis, 5 November 2026',
                            'aturan_hadir_manual': {
                              'pilih_status_masuk': true,
                              'poin': 5,
                              'poin_terlambat': 15,
                              'catatan_tanpa_kartu_opsional': true,
                            },
                            'item': {
                              'siswa': {'nama': 'Siswa Uji'},
                              'presensi': {
                                'status': 'hadir',
                                'sumber': 'guru_piket',
                                'alasan_hadir_manual': 'input_manual_petugas',
                                'jam_masuk': '06:55',
                              },
                            },
                          }),
                        ),
                      );
                },
                child: const Text('Koreksi'),
              ),
            ),
          ),
        ),
      );
      await tester.tap(find.text('Koreksi'));
      await tester.pumpAndSettle();
      expect(find.text('Jam masuk'), findsNothing);
      final reason = find.byKey(
        const Key('attendance-correction-manual-reason'),
      );
      await tester.ensureVisible(reason);
      await tester.tap(reason);
      await tester.pumpAndSettle();
      await tester.tap(
        find.text(ManualAttendanceRule.reasons['kartu_hilang']!).last,
      );
      await tester.pumpAndSettle();
      expect(
        find.text('Tepat waktu: 5 poin. Terlambat: 15 poin.'),
        findsOneWidget,
      );
      final status = find.byKey(
        const Key('attendance-correction-entry-status'),
      );
      await tester.ensureVisible(status);
      await tester.tap(status);
      await tester.pumpAndSettle();
      await tester.tap(find.text('Hadir tepat waktu').last);
      await tester.pumpAndSettle();
      expect(
        find.text('Hadir tepat waktu: 5 poin tanpa kartu.'),
        findsOneWidget,
      );
      expect(find.text('Catatan (opsional)'), findsOneWidget);
      await tester.ensureVisible(find.text('Simpan Koreksi'));
      await tester.tap(find.text('Simpan Koreksi'));
      await tester.pumpAndSettle();
      expect(result?.manualReason, 'kartu_hilang');
      expect(result?.manualCheckInStatus, 'tepat_waktu');
      expect(result?.checkInTime, isNull);
      expect(result?.notes, '');
      expect(tester.takeException(), isNull);
    },
  );
}
