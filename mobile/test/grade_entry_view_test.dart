import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:nusa/core/theme/app_theme.dart';
import 'package:nusa/features/grade_entry/data/grade_entry_remote_data_source.dart';
import 'package:nusa/features/grade_entry/domain/grade_entry.dart';
import 'package:nusa/features/grade_entry/presentation/grade_entry_view.dart';
import 'package:nusa/shared/widgets/nusa_form_widgets.dart';

void main() {
  testWidgets('input nilai menyimpan perubahan dan mempublikasikan nilai', (
    tester,
  ) async {
    final remote = _FakeGradeEntryRemoteDataSource();
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          gradeEntryRemoteDataSourceProvider.overrideWithValue(remote),
        ],
        child: MaterialApp(theme: AppTheme.light, home: const GradeEntryView()),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Input Nilai'), findsOneWidget);
    expect(find.byKey(const Key('grade-publication-card')), findsOneWidget);

    await tester.scrollUntilVisible(
      find.byKey(const Key('grade-score-101')),
      300,
      scrollable: find.byType(Scrollable).last,
    );
    expect(find.text('Alya Nilai Mobile'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('grade-score-101')), '92.5');
    await tester.tap(find.byKey(const Key('save-grades')));
    await tester.pumpAndSettle();

    expect(remote.savedScore, 92.5);
    expect(find.textContaining('Nilai berhasil disimpan'), findsOneWidget);

    await tester.scrollUntilVisible(
      find.byKey(const Key('publish-grades')),
      -300,
      scrollable: find.byType(Scrollable).last,
    );
    await tester.tap(find.byKey(const Key('publish-grades')));
    await tester.pumpAndSettle();
    expect(find.text('Publikasikan nilai?'), findsOneWidget);
    await tester.tap(find.byKey(const Key('confirm-publish-grades')));
    await tester.pumpAndSettle();

    expect(remote.published, isTrue);
    expect(find.text('Sudah dipublikasikan'), findsOneWidget);
  });

  testWidgets('mengurutkan pilihan komponen tidak mengganti komponen aktif', (
    tester,
  ) async {
    final remote = _FakeGradeEntryRemoteDataSource(otherComponentValueCount: 1);
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          gradeEntryRemoteDataSourceProvider.overrideWithValue(remote),
        ],
        child: MaterialApp(theme: AppTheme.light, home: const GradeEntryView()),
      ),
    );
    await tester.pumpAndSettle();
    final componentFilter = find.byWidgetPredicate(
      (widget) =>
          widget is NusaDropdownField<int> &&
          widget.fieldKey == const Key('grade-entry-component-filter'),
    );
    expect(
      tester
          .widget<NusaDropdownField<int>>(componentFilter)
          .options
          .map((item) => item.value),
      [602, 601],
    );
    final fetchCount = remote.requestedComponentIds.length;

    await tester.tap(find.byKey(const Key('grade-entry-date-sort')));
    await tester.pumpAndSettle();
    await tester.tap(
      find.ancestor(
        of: find.text('Terlama dahulu'),
        matching: find.byType(CheckedPopupMenuItem<bool>),
      ),
    );
    await tester.pumpAndSettle();

    final field = tester.widget<NusaDropdownField<int>>(componentFilter);
    expect(field.options.map((item) => item.value), [601, 602]);
    expect(field.value, 601);
    expect(remote.requestedComponentIds.length, fetchCount);
    expect(tester.takeException(), isNull);
  });

  for (final hasOtherGrade in [false, true]) {
    testWidgets(
      'publikasi setelah autosave nilai kosong atau nol ($hasOtherGrade)',
      (tester) async {
        final remote = _FakeGradeEntryRemoteDataSource(
          otherComponentValueCount: hasOtherGrade ? 1 : 0,
        )..savedScore = null;
        await tester.pumpWidget(
          ProviderScope(
            overrides: [
              gradeEntryRemoteDataSourceProvider.overrideWithValue(remote),
            ],
            child: MaterialApp(
              theme: AppTheme.light,
              home: const GradeEntryView(),
            ),
          ),
        );
        await tester.pumpAndSettle();
        final publish = find.byKey(const Key('publish-grades'));
        final score = find.byKey(const Key('grade-score-101'));
        Future<void> checkPublish(bool enabled) async {
          await tester.scrollUntilVisible(
            publish,
            -300,
            scrollable: find.byType(Scrollable).last,
          );
          expect(
            tester.widget<FilledButton>(publish).onPressed != null,
            enabled,
          );
        }

        await checkPublish(hasOtherGrade);
        for (final value in ['0', '']) {
          await tester.scrollUntilVisible(
            score,
            300,
            scrollable: find.byType(Scrollable).last,
          );
          await tester.enterText(score, value);
          await tester.pump(const Duration(milliseconds: 901));
          await tester.pumpAndSettle();
          expect(remote.savedScore, value.isEmpty ? null : 0);
          await checkPublish(value.isNotEmpty || hasOtherGrade);
        }
        expect(remote.saveCalls, 2);
      },
    );
  }

  testWidgets('input nilai predikat menampilkan pilihan yang sesuai', (
    tester,
  ) async {
    final remote = _FakeGradeEntryRemoteDataSource(predicateMode: true);
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          gradeEntryRemoteDataSourceProvider.overrideWithValue(remote),
        ],
        child: MaterialApp(theme: AppTheme.light, home: const GradeEntryView()),
      ),
    );
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(
      find.byKey(const Key('grade-predicate-101')),
      300,
      scrollable: find.byType(Scrollable).last,
    );
    expect(find.byKey(const Key('grade-predicate-101')), findsOneWidget);
    expect(find.byKey(const Key('grade-score-101')), findsNothing);
    await tester.tap(find.byKey(const Key('grade-predicate-101')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('SB').last);
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('save-grades')));
    await tester.pumpAndSettle();

    expect(remote.savedPredicate, 'SB');
  });

  testWidgets('mengganti semester mereset komponen sebelum memuat ulang', (
    tester,
  ) async {
    final remote = _FakeGradeEntryRemoteDataSource();
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          gradeEntryRemoteDataSourceProvider.overrideWithValue(remote),
        ],
        child: MaterialApp(theme: AppTheme.light, home: const GradeEntryView()),
      ),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('grade-entry-semester-filter')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Genap').last);
    await tester.pumpAndSettle();

    expect(remote.requestedSemesters.last, 'genap');
    expect(remote.requestedComponentIds.last, isNull);
  });

  testWidgets('nilai tersimpan otomatis setelah pengguna berhenti mengetik', (
    tester,
  ) async {
    final remote = _FakeGradeEntryRemoteDataSource();
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          gradeEntryRemoteDataSourceProvider.overrideWithValue(remote),
        ],
        child: MaterialApp(theme: AppTheme.light, home: const GradeEntryView()),
      ),
    );
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(
      find.byKey(const Key('grade-score-101')),
      300,
      scrollable: find.byType(Scrollable).last,
    );
    await tester.enterText(find.byKey(const Key('grade-score-101')), '91');
    await tester.pump(const Duration(milliseconds: 450));
    await tester.enterText(find.byKey(const Key('grade-score-101')), '93.5');
    await tester.pump(const Duration(milliseconds: 899));
    expect(remote.saveCalls, 0);

    await tester.pump(const Duration(milliseconds: 2));
    await tester.pumpAndSettle();

    expect(remote.saveCalls, 1);
    expect(remote.savedScore, 93.5);
    expect(find.text('Tersimpan otomatis'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  for (final allowReplacement in [false, true]) {
    testWidgets('CBT mengunci nilai per siswa ($allowReplacement)', (
      tester,
    ) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = const Size(390, 780);
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final remote = _FakeGradeEntryRemoteDataSource(
        centralCbt: true,
        allowReplacement: allowReplacement,
      )..savedScore = null;
      await tester.pumpWidget(
        ProviderScope(
          overrides: [
            gradeEntryRemoteDataSourceProvider.overrideWithValue(remote),
          ],
          child: MaterialApp(
            theme: AppTheme.light,
            home: const GradeEntryView(),
          ),
        ),
      );
      await tester.pumpAndSettle();

      final replacement = find.byKey(const Key('grade-score-101'));
      final realCbt = find.byKey(const Key('grade-score-102'));
      final save = find.byKey(const Key('save-grades'));
      await tester.scrollUntilVisible(
        realCbt,
        180,
        scrollable: find.byType(Scrollable).first,
      );
      expect(tester.widget<TextFormField>(realCbt).enabled, isFalse);
      expect(tester.widget<TextFormField>(realCbt).initialValue, '75');
      expect(
        tester.widget<TextFormField>(replacement).enabled,
        allowReplacement,
      );
      if (!allowReplacement) {
        expect(find.text('Jadwal CBT belum berakhir.'), findsWidgets);
        expect(save, findsNothing);
        return;
      }

      await tester.ensureVisible(replacement);
      await tester.enterText(replacement, '0');
      await tester.pump(const Duration(seconds: 2));
      expect(remote.saveCalls, 0);
      await tester.tap(save);
      await tester.pumpAndSettle();
      expect(remote.saveCalls, 0);
      expect(
        find.textContaining('Isi alasan nilai pengganti untuk Alya'),
        findsWidgets,
      );

      final reason = find.byKey(const Key('grade-notes-101'));
      await tester.ensureVisible(reason);
      await tester.tap(reason);
      await tester.pumpAndSettle();
      await tester.enterText(
        find.byKey(const Key('grade-notes-input')),
        'Ujian pengganti di kelas.',
      );
      await tester.tap(find.byKey(const Key('save-grade-notes')));
      await tester.pumpAndSettle();
      expect(remote.saveCalls, 0);
      await tester.tap(save);
      await tester.pumpAndSettle();
      expect(remote.saveCalls, 1);
      expect(remote.lastSaved?.scores, {101: 0});
      expect(remote.lastSaved?.predicates, isEmpty);
      expect(remote.lastSaved?.notes, {101: 'Ujian pengganti di kelas.'});
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('menutup catatan aman dan catatan ikut autosave', (tester) async {
    final remote = _FakeGradeEntryRemoteDataSource();
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          gradeEntryRemoteDataSourceProvider.overrideWithValue(remote),
        ],
        child: MaterialApp(theme: AppTheme.light, home: const GradeEntryView()),
      ),
    );
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(
      find.byKey(const Key('grade-notes-101')),
      300,
      scrollable: find.byType(Scrollable).last,
    );
    await tester.tap(find.byKey(const Key('grade-notes-101')));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const Key('grade-notes-input')),
      'Perlu pendampingan pada materi pecahan.',
    );
    await tester.tap(find.byKey(const Key('save-grade-notes')));
    await tester.pumpAndSettle();

    expect(tester.takeException(), isNull);
    expect(
      find.text('Perlu pendampingan pada materi pecahan.'),
      findsOneWidget,
    );

    await tester.pump(const Duration(milliseconds: 901));
    await tester.pumpAndSettle();

    expect(remote.saveCalls, 1);
    expect(remote.savedNotes, 'Perlu pendampingan pada materi pecahan.');
    expect(find.text('Tersimpan otomatis'), findsOneWidget);

    await tester.tap(find.byKey(const Key('grade-notes-101')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('grade-notes-input')), findsOneWidget);
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('grade-notes-input')), findsNothing);
    expect(tester.takeException(), isNull);
  });
}

final class _FakeGradeEntryRemoteDataSource
    implements GradeEntryRemoteDataSource {
  _FakeGradeEntryRemoteDataSource({
    this.predicateMode = false,
    this.otherComponentValueCount = 0,
    this.centralCbt = false,
    this.allowReplacement = false,
  });

  final bool predicateMode;
  final int otherComponentValueCount;
  final bool centralCbt;
  final bool allowReplacement;
  GradeEntryFormValue? lastSaved;
  double? savedScore = 80;
  String? savedPredicate;
  String? savedNotes;
  bool published = false;
  int saveCalls = 0;
  final List<String> requestedSemesters = [];
  final List<int?> requestedComponentIds = [];

  @override
  Future<GradeEntryPage> fetch({
    required int? assignmentId,
    required String semester,
    required int? componentId,
  }) async {
    requestedSemesters.add(semester);
    requestedComponentIds.add(componentId);
    final hasValue = predicateMode
        ? savedPredicate != null
        : savedScore != null;
    return GradeEntryPage(
      assignments: [
        GradeEntryAssignment(
          id: 91,
          academicYearId: 5,
          academicYearName: '2026/2027',
          activeAcademicYear: true,
          classId: 8,
          className: 'VIII.A',
          grade: 8,
          subjectId: 11,
          subjectCode: predicateMode ? 'PD' : 'MTK',
          subjectName: predicateMode
              ? 'Pengembangan Diri'
              : 'Matematika Mobile',
          assessmentMode: predicateMode ? 'predikat' : 'angka',
          employeeId: 31,
          employeeName: 'Guru Mobile Uji',
          employeeNip: '198808242026081001',
        ),
      ],
      components: [
        const GradeEntryComponent(
          id: 601,
          assignmentId: 91,
          semester: 'ganjil',
          type: 'formatif',
          typeLabel: 'Formatif',
          name: 'Kuis Aljabar Mobile',
          assessmentDate: '2026-09-01',
          order: 1,
        ),
        if (otherComponentValueCount > 0)
          const GradeEntryComponent(
            id: 602,
            assignmentId: 91,
            semester: 'ganjil',
            type: 'sumatif',
            typeLabel: 'Sumatif',
            name: 'Sumatif Mobile',
            assessmentDate: '2026-09-15',
            order: 2,
          ),
      ],
      selectedComponent: const GradeEntryComponent(
        id: 601,
        assignmentId: 91,
        semester: 'ganjil',
        type: 'formatif',
        typeLabel: 'Formatif',
        name: 'Kuis Aljabar Mobile',
        order: 1,
      ),
      students: [
        GradeEntryStudent(
          membershipId: 301,
          attendanceNumber: 1,
          studentId: 101,
          name: 'Alya Nilai Mobile',
          nis: '20260071',
          nisn: '0011223371',
          score: predicateMode ? null : savedScore,
          predicate: predicateMode ? savedPredicate : null,
          notes: savedNotes,
          canInputScore: allowReplacement,
          lockReason: centralCbt && !allowReplacement
              ? 'Jadwal CBT belum berakhir.'
              : null,
        ),
        GradeEntryStudent(
          membershipId: 302,
          attendanceNumber: 2,
          studentId: 102,
          name: 'Bima Nilai Mobile',
          score: centralCbt ? 75 : null,
          lockReason: centralCbt ? 'Siswa sudah mengerjakan CBT.' : null,
        ),
      ],
      summary: GradeEntrySummary(
        studentCount: 2,
        filledCount: hasValue ? 1 : 0,
        emptyCount: hasValue ? 1 : 2,
        average: predicateMode ? null : savedScore,
      ),
      publication: GradePublication(
        status: published ? 'dipublikasikan' : 'draf',
        published: published,
        publishedAt: published ? '2026-08-27T08:00:00+07:00' : null,
        publishedAtLabel: published ? '27-08-2026 08:00 WIB' : null,
        componentCount: otherComponentValueCount > 0 ? 2 : 1,
        valueCount: (hasValue ? 1 : 0) + otherComponentValueCount,
        targetCount: otherComponentValueCount > 0 ? 4 : 2,
        canPublish: hasValue || otherComponentValueCount > 0,
        canUnpublish: published,
      ),
      filter: GradeEntryFilter(
        assignmentId: assignmentId ?? 91,
        semester: semester,
        componentId: componentId ?? 601,
      ),
      assessmentMode: predicateMode ? 'predikat' : 'angka',
      predicateOptions: const ['SB', 'B', 'C', 'K'],
      canInput: !centralCbt,
      isCentralCbt: centralCbt,
      canInputReplacement: allowReplacement,
      cbtLockReason: centralCbt && !allowReplacement
          ? 'Jadwal CBT belum berakhir.'
          : null,
    );
  }

  @override
  Future<String> save(GradeEntryFormValue value) async {
    saveCalls++;
    lastSaved = value;
    savedScore = value.scores[101];
    savedPredicate = value.predicates[101];
    savedNotes = value.notes[101];
    published = false;
    return 'Nilai berhasil disimpan sebagai draf.';
  }

  @override
  Future<String> publish({
    required int assignmentId,
    required String semester,
  }) async {
    published = true;
    return 'Nilai berhasil dipublikasikan.';
  }

  @override
  Future<String> unpublish({
    required int assignmentId,
    required String semester,
  }) async {
    published = false;
    return 'Nilai berhasil dikembalikan menjadi draf.';
  }
}
