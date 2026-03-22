import 'secure_storage.dart';
import 'package:flutter/foundation.dart';

class SessionManager {
  static Future<bool> isAuthenticated() async {
    final token = await SecureStorage.getToken();
    debugPrint('SessionManager.isAuthenticated token: $token');
    return token != null && token.isNotEmpty;
  }

  static Future<void> logout() async {
    await SecureStorage.clear();
  }
}
