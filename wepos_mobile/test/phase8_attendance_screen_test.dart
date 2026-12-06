import 'dart:convert';

import 'package:dio/dio.dart';
// ignore: deprecated_member_use
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:wepos_mobile/config/app_config.dart';
import 'package:wepos_mobile/screens/attendance/attendance_screen.dart';
import 'package:wepos_mobile/services/api_service.dart';

import 'support/mobile_test_doubles.dart';

void main() {
  setUp(() {
    SharedPreferences.setMockInitialValues({
      AppConfig.originKey: 'https://toko.example',
    });
  });

  testWidgets('AttendanceScreen submits 6-digit PIN and triggers face check-in', (
    tester,
  ) async {
    final adapter = RecordingAdapter((options) {
      if (options.path.endsWith('/employees')) {
        return jsonBody({
          'data': [
            {
              'id': 7,
              'name': 'Kasir Rina',
              'has_pin': true,
              'has_face': true,
              'face_photo': null,
              'is_clocked_in': false,
            },
          ],
        }, 200);
      }

      if (options.path.endsWith('/attendance/pin')) {
        return jsonBody({
          'data': {
            'id': 11,
            'user_id': 7,
            'user_name': 'Kasir Rina',
            'clock_in_at': '2026-12-06T08:00:00Z',
            'clock_out_at': null,
            'duration_minutes': null,
            'method': 'pin',
            'notes': null,
          },
        }, 201);
      }

      if (options.path.endsWith('/attendance/face')) {
        return jsonBody({
          'data': {
            'id': 12,
            'user_id': 7,
            'user_name': 'Kasir Rina',
            'clock_in_at': '2026-12-06T08:05:00Z',
            'clock_out_at': null,
            'duration_minutes': null,
            'method': 'face',
            'match_score': 1.0,
            'photo_path': null,
            'notes': null,
          },
        }, 201);
      }

      return jsonBody({'message': 'Not found'}, 404);
    });

    final dio = Dio()..httpClientAdapter = adapter;
    final api = ApiService.withDependencies(
      store: MemorySessionStore()..value = fakeToken,
      dio: dio,
    );
    await api.init(await SharedPreferences.getInstance());
    await api.restoreToken();

    tester.view.physicalSize = const Size(420, 900);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    await tester.pumpWidget(
      MaterialApp(
        home: AttendanceScreen(api: api),
      ),
    );
    await tester.pumpAndSettle();

    // Enter 6-digit PIN '123456'
    for (final digit in ['1', '2', '3', '4', '5', '6']) {
      await tester.tap(find.text(digit));
      await tester.pump();
    }

    final pinSubmit = find.widgetWithText(FilledButton, 'Masuk');
    await tester.ensureVisible(pinSubmit);
    await tester.tap(pinSubmit);
    await tester.pumpAndSettle();

    final pinRequest = adapter.requests.firstWhere(
      (r) => r.path.endsWith('/attendance/pin'),
    );
    final pinBody = pinRequest.data is String
        ? jsonDecode(pinRequest.data as String) as Map<String, dynamic>
        : Map<String, dynamic>.from(pinRequest.data as Map);
    expect(pinBody['pin'], '123456');
    expect(pinBody['mode'], 'in');
    expect(find.textContaining('Kasir Rina'), findsOneWidget);

    // Switch to Staf & Face tab
    await tester.tap(find.text('Staf & Face'));
    await tester.pumpAndSettle();

    expect(find.text('Kasir Rina'), findsOneWidget);
    expect(find.text('Wajah Siap'), findsOneWidget);

    await tester.tap(find.widgetWithText(FilledButton, 'Masuk'));
    await tester.pumpAndSettle();

    final faceRequest = adapter.requests.firstWhere(
      (r) => r.path.endsWith('/attendance/face'),
    );
    final faceBody = faceRequest.data is String
        ? jsonDecode(faceRequest.data as String) as Map<String, dynamic>
        : Map<String, dynamic>.from(faceRequest.data as Map);
    expect(faceBody['employee_id'], 7);
    expect(faceBody['mode'], 'in');
  });
}
