import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../app_state.dart';
import '../theme.dart';
import 'chrome.dart';

enum _AuthMode { login, register, otp }

class LoginPage extends StatefulWidget {
  const LoginPage({
    super.key,
    required this.state,
    required this.onAuthenticated,
    required this.onVerificationSent,
    this.pendingEmail,
  });

  final AppState state;
  final VoidCallback onAuthenticated;
  final ValueChanged<String> onVerificationSent;
  final String? pendingEmail;

  @override
  State<LoginPage> createState() => _LoginPageState();
}

class _LoginPageState extends State<LoginPage> {
  final email = TextEditingController();
  final password = TextEditingController();
  final confirmPassword = TextEditingController();
  final otpDigits = List.generate(6, (_) => TextEditingController());
  final otpFocus = List.generate(6, (_) => FocusNode());
  bool busy = false;
  String? error;
  late _AuthMode mode =
      widget.pendingEmail != null ? _AuthMode.otp : _AuthMode.login;

  String get otpCode => otpDigits.map((c) => c.text).join();

  @override
  void initState() {
    super.initState();
    if (widget.pendingEmail != null) {
      email.text = widget.pendingEmail!;
    }
  }

  @override
  void dispose() {
    email.dispose();
    password.dispose();
    confirmPassword.dispose();
    for (final controller in otpDigits) {
      controller.dispose();
    }
    for (final node in otpFocus) {
      node.dispose();
    }
    super.dispose();
  }

  void _clearOtp() {
    for (final controller in otpDigits) {
      controller.clear();
    }
  }

  void _onOtpDigitChanged(int index, String value) {
    final digitsOnly = value.replaceAll(RegExp(r'[^0-9]'), '');
    if (digitsOnly.length > 1) {
      for (var i = 0; i < 6; i++) {
        otpDigits[i].text =
            i < digitsOnly.length ? digitsOnly[i] : '';
      }
      final next = digitsOnly.length.clamp(0, 5);
      otpFocus[next].requestFocus();
      setState(() {});
      return;
    }

    final digit = digitsOnly.isEmpty ? '' : digitsOnly[digitsOnly.length - 1];
    if (otpDigits[index].text != digit) {
      otpDigits[index].text = digit;
      otpDigits[index].selection =
          TextSelection.collapsed(offset: digit.length);
    }

    if (digit.isNotEmpty && index < 5) {
      otpFocus[index + 1].requestFocus();
    } else if (digit.isEmpty && index > 0) {
      otpFocus[index - 1].requestFocus();
    }
    setState(() {});
  }

  String? _validateRegister() {
    final mail = email.text.trim();
    final pass = password.text;
    final confirm = confirmPassword.text;
    if (mail.isEmpty) {
      return 'Enter your email.';
    }
    if (!RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(mail)) {
      return 'Enter an email with a dot after the @.';
    }
    if (pass.isEmpty) {
      return 'Enter a password.';
    }
    if (pass.length < 8) {
      return 'Password must be at least 8 characters.';
    }
    if (confirm.isEmpty) {
      return 'Confirm your password.';
    }
    if (pass != confirm) {
      return 'Password confirmation does not match.';
    }
    return null;
  }

  String? _validateLogin() {
    final mail = email.text.trim();
    if (mail.isEmpty) {
      return 'Enter your email.';
    }
    if (!RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(mail)) {
      return 'Enter an email with a dot after the @.';
    }
    if (password.text.isEmpty) {
      return 'Enter your password.';
    }
    return null;
  }

  String? _validateOtp() {
    final code = otpCode;
    if (email.text.trim().isEmpty) {
      return 'Enter your email.';
    }
    if (code.length != 6 || int.tryParse(code) == null) {
      return 'Enter the 6-digit verification code.';
    }
    return null;
  }

  Future<void> submitLogin() async {
    final validationError = _validateLogin();
    if (validationError != null) {
      setState(() => error = validationError);
      return;
    }
    setState(() {
      busy = true;
      error = null;
    });
    try {
      final status = await widget.state.login(email.text, password.text);
      if (!mounted) {
        return;
      }
      if (status == 'authenticated') {
        widget.onAuthenticated();
      } else if (status == 'otp_sent') {
        widget.onVerificationSent(email.text.trim());
        setState(() {
          mode = _AuthMode.otp;
          _clearOtp();
        });
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (mounted) {
            otpFocus.first.requestFocus();
          }
        });
      }
    } on ApiException catch (failure) {
      setState(() => error = failure.message);
    } catch (_) {
      setState(() => error =
          'Could not reach Case Book. Check that the server is running.');
    } finally {
      if (mounted) {
        setState(() => busy = false);
      }
    }
  }

  Future<void> submitRegister() async {
    final validationError = _validateRegister();
    if (validationError != null) {
      setState(() => error = validationError);
      return;
    }
    setState(() {
      busy = true;
      error = null;
    });
    try {
      await widget.state.register(email.text, password.text, confirmPassword.text);
      if (!mounted) {
        return;
      }
      widget.onVerificationSent(email.text.trim());
      setState(() {
        mode = _AuthMode.otp;
        _clearOtp();
      });
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) {
          otpFocus.first.requestFocus();
        }
      });
    } on ApiException catch (failure) {
      setState(() => error = failure.message);
    } catch (_) {
      setState(() => error =
          'Could not reach Case Book. Check that the server is running.');
    } finally {
      if (mounted) {
        setState(() => busy = false);
      }
    }
  }

  Future<void> submitOtp() async {
    final validationError = _validateOtp();
    if (validationError != null) {
      setState(() => error = validationError);
      return;
    }
    setState(() {
      busy = true;
      error = null;
    });
    try {
      await widget.state.verifyOtp(email.text, otpCode);
      if (mounted) {
        widget.onAuthenticated();
      }
    } on ApiException catch (failure) {
      setState(() => error = failure.message);
    } catch (_) {
      setState(() => error = 'Could not verify that code.');
    } finally {
      if (mounted) {
        setState(() => busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final subtitle = switch (mode) {
      _AuthMode.register => 'Create your account',
      _AuthMode.otp => 'Enter verification code',
      _AuthMode.login => 'Sign in with email and password',
    };

    return Scaffold(
      backgroundColor: Colors.white,
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Container(
                padding: const EdgeInsets.all(28),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(24),
                  border: Border.all(color: casebookLine),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        const Image(
                          image: AssetImage(
                            'assets/img/android-chrome-512x512.png',
                          ),
                          width: 40,
                          height: 40,
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const Text(
                                'Case Book',
                                style: TextStyle(
                                  fontSize: 22,
                                  fontWeight: FontWeight.w700,
                                  color: casebookText,
                                ),
                              ),
                              Text(
                                subtitle,
                                style: const TextStyle(color: casebookMuted),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 24),
                    if (error != null && mode != _AuthMode.otp)
                      Padding(
                        padding: const EdgeInsets.only(bottom: 12),
                        child: Text(
                          error!,
                          style: const TextStyle(color: Color(0xFFDC2626)),
                        ),
                      ),
                    if (mode != _AuthMode.otp) ...[
                      TextField(
                        controller: email,
                        keyboardType: TextInputType.emailAddress,
                        autofocus: true,
                        decoration:
                            casebookField('Email', hint: 'you@firm.com'),
                      ),
                      const SizedBox(height: 16),
                      TextField(
                        controller: password,
                        obscureText: true,
                        decoration: casebookField('Password'),
                        onSubmitted: (_) => mode == _AuthMode.register
                            ? submitRegister()
                            : submitLogin(),
                      ),
                      if (mode == _AuthMode.register) ...[
                        const SizedBox(height: 16),
                        TextField(
                          controller: confirmPassword,
                          obscureText: true,
                          decoration: casebookField('Confirm password'),
                          onSubmitted: (_) => submitRegister(),
                        ),
                      ],
                      const SizedBox(height: 16),
                      CasebookSubmitButton(
                        label: mode == _AuthMode.register
                            ? 'Sign up'
                            : 'Sign in',
                        busy: busy,
                        onPressed: mode == _AuthMode.register
                            ? submitRegister
                            : submitLogin,
                      ),
                      const SizedBox(height: 16),
                      Center(
                        child: TextButton(
                          onPressed: busy
                              ? null
                              : () => setState(() {
                                    error = null;
                                    mode = mode == _AuthMode.register
                                        ? _AuthMode.login
                                        : _AuthMode.register;
                                  }),
                          child: Text(
                            mode == _AuthMode.register
                                ? 'Already have an account? Sign in'
                                : 'Create user',
                            style: const TextStyle(
                              color: casebookBlue,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                      ),
                    ] else ...[
                      Container(
                        width: double.infinity,
                        padding: const EdgeInsets.all(18),
                        decoration: BoxDecoration(
                          gradient: const LinearGradient(
                            begin: Alignment.topLeft,
                            end: Alignment.bottomRight,
                            colors: [Color(0xFFF0FDFA), Colors.white],
                          ),
                          borderRadius: BorderRadius.circular(18),
                          border: Border.all(color: const Color(0xFF99F6E4)),
                          boxShadow: const [
                            BoxShadow(
                              color: Color(0x140F766E),
                              blurRadius: 16,
                              offset: Offset(0, 6),
                            ),
                          ],
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            const Row(
                              children: [
                                DecoratedBox(
                                  decoration: BoxDecoration(
                                    gradient: LinearGradient(
                                      colors: [
                                        Color(0xFF14B8A6),
                                        Color(0xFF0F766E),
                                      ],
                                    ),
                                    borderRadius: BorderRadius.all(
                                      Radius.circular(12),
                                    ),
                                  ),
                                  child: SizedBox(
                                    width: 40,
                                    height: 40,
                                    child: Icon(
                                      Icons.mark_email_read_outlined,
                                      color: Colors.white,
                                      size: 22,
                                    ),
                                  ),
                                ),
                                SizedBox(width: 12),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        'OTP verification',
                                        style: TextStyle(
                                          color: Color(0xFF0F766E),
                                          fontSize: 17,
                                          fontWeight: FontWeight.w700,
                                        ),
                                      ),
                                      SizedBox(height: 2),
                                      Text(
                                        'Enter the 6-digit code sent to your email.',
                                        style: TextStyle(
                                          color: Color(0xFF0F766E),
                                          fontSize: 12,
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 16),
                            Text(
                              'We sent a code to ${email.text.trim()}.',
                              style: const TextStyle(
                                color: Color(0xFF134E4A),
                                fontSize: 13,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                            if (error != null) ...[
                              const SizedBox(height: 10),
                              Text(
                                error!,
                                style: const TextStyle(
                                  color: Color(0xFFDC2626),
                                  fontSize: 13,
                                ),
                              ),
                            ],
                            const SizedBox(height: 14),
                            TextField(
                              controller: email,
                              readOnly: true,
                              decoration: casebookField('Email'),
                            ),
                            const SizedBox(height: 12),
                            const Text(
                              'Verification code',
                              style: TextStyle(
                                color: Color(0xFF0F766E),
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                            const SizedBox(height: 8),
                            Row(
                              mainAxisAlignment: MainAxisAlignment.center,
                              children: List.generate(6, (index) {
                                return Padding(
                                  padding: EdgeInsets.only(
                                    right: index == 5 ? 0 : 6,
                                  ),
                                  child: SizedBox(
                                    width: 36,
                                    height: 40,
                                    child: TextField(
                                      controller: otpDigits[index],
                                      focusNode: otpFocus[index],
                                      autofocus: index == 0,
                                      keyboardType: TextInputType.number,
                                      textAlign: TextAlign.center,
                                      textAlignVertical:
                                          TextAlignVertical.center,
                                      maxLength: 6,
                                      style: const TextStyle(
                                        fontSize: 16,
                                        fontWeight: FontWeight.w600,
                                        height: 1.1,
                                        color: casebookText,
                                      ),
                                      decoration: InputDecoration(
                                        counterText: '',
                                        isDense: true,
                                        filled: true,
                                        fillColor: Colors.white,
                                        contentPadding:
                                            const EdgeInsets.symmetric(
                                          vertical: 8,
                                          horizontal: 0,
                                        ),
                                        enabledBorder: OutlineInputBorder(
                                          borderRadius:
                                              BorderRadius.circular(8),
                                          borderSide: const BorderSide(
                                            color: Color(0xFF99F6E4),
                                          ),
                                        ),
                                        focusedBorder: OutlineInputBorder(
                                          borderRadius:
                                              BorderRadius.circular(8),
                                          borderSide: const BorderSide(
                                            color: Color(0xFF0F766E),
                                            width: 1.5,
                                          ),
                                        ),
                                      ),
                                      onChanged: (value) =>
                                          _onOtpDigitChanged(index, value),
                                      onSubmitted: (_) {
                                        if (otpCode.length == 6) {
                                          submitOtp();
                                        }
                                      },
                                    ),
                                  ),
                                );
                              }),
                            ),
                            const SizedBox(height: 12),
                            FilledButton(
                              style: FilledButton.styleFrom(
                                backgroundColor: const Color(0xFF0F766E),
                                foregroundColor: Colors.white,
                                minimumSize: const Size.fromHeight(48),
                                shape: RoundedRectangleBorder(
                                  borderRadius: BorderRadius.circular(12),
                                ),
                              ),
                              onPressed: busy ? null : submitOtp,
                              child: Text(
                                busy ? 'Verifying…' : 'Verify and continue',
                                style: const TextStyle(
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 12),
                      Center(
                        child: TextButton(
                          onPressed: busy
                              ? null
                              : () => setState(() {
                                    error = null;
                                    mode = _AuthMode.login;
                                  }),
                          child: const Text(
                            'Back to sign in',
                            style: TextStyle(
                              color: casebookBlue,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
