import 'package:flutter/material.dart';
import 'package:flutter/foundation.dart';
import '../../core/secure_storage.dart';

class SplashPage extends StatefulWidget {
  const SplashPage({super.key});

  @override
  State<SplashPage> createState() => _SplashPageState();
}

class _SplashPageState extends State<SplashPage> {
  @override
  void initState() {
    super.initState();
    _checkSession();
  }

  Future<void> _checkSession() async {
    debugPrint('SPLASH INIT');
    final token = await SecureStorage.getToken();
    debugPrint('TOKEN LEIDO: ${token != null}');
    if (!mounted) return;

    if (token != null && token.isNotEmpty) {
      debugPrint('TOKEN EXISTE - IR A HOME');
      Navigator.pushReplacementNamed(context, '/home');
    } else {
      debugPrint('NO TOKEN - IR A LOGIN');
      Navigator.pushReplacementNamed(context, '/login');
    }
  }

  @override
  Widget build(BuildContext context) {
    return const Scaffold(body: Center(child: CircularProgressIndicator()));
  }
}
