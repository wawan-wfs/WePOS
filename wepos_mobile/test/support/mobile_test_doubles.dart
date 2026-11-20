import 'dart:async';
import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:wepos_mobile/services/mobile_session_store.dart';

class MemorySessionStore implements MobileSessionStore {
  String? value;

  @override
  Future<String?> read() async => value;

  @override
  Future<void> write(String value) async { this.value = value; }

  @override
  Future<void> clear() async { value = null; }
}

class RecordingAdapter implements HttpClientAdapter {
  RecordingAdapter(this.reply);
  final FutureOr<ResponseBody> Function(RequestOptions) reply;
  final requests = <RequestOptions>[];

  @override
  Future<ResponseBody> fetch(RequestOptions options,
      Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    requests.add(options);
    return reply(options);
  }

  @override
  void close({bool force = false}) {}
}

ResponseBody jsonBody(Object body, int status) => ResponseBody.fromString(
  jsonEncode(body), status, headers: {Headers.contentTypeHeader: [Headers.jsonContentType]},
);

final fakeToken = List.filled(64, 'a').join();
const fakeProfile = {
  'id': 2, 'name': 'Kasir Uji', 'email': 'kasir@example.test',
  'role': 'cashier', 'store_id': 1, 'store_name': 'Toko Uji',
};
