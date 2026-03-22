import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:flutter/foundation.dart';
import '../../core/secure_storage.dart';

class AuthService {
  static const String baseUrl = 'https://TU_DOMINIO/public/api';

  static Future<bool> login(String email, String password) async {
    try {
      final response = await http.post(
        Uri.parse('$baseUrl/auth/login_mobile.php'),
        headers: const {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
        },
        body: jsonEncode({
          'email': email,
          'password': password,
        }),
      );

      debugPrint('AuthService.login statusCode: ${response.statusCode}');
      debugPrint('AuthService.login body: ${response.body}');
      if (response.statusCode != 200) return false;

      final decoded = jsonDecode(response.body);
      final token = decoded['access_token'];
      final role = decoded['role'];

      if (token is! String || token.isEmpty) return false;

      await SecureStorage.saveToken(token);
      debugPrint('TOKEN GUARDADO');
      if (role is String && role.isNotEmpty) {
        await SecureStorage.saveRole(role);
      }
      debugPrint('AuthService.login token guardado: ${token.isNotEmpty}');
      return true;
    } catch (_) {
      return false;
    }
  }
}
