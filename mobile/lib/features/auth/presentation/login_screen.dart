import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/config/env.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/form_widgets.dart';
import '../application/session_controller.dart';

/// Connexion unique pour le propriétaire, les gestionnaires et les chauffeurs.
class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> with ApiFormState {
  final _identifier = TextEditingController();
  final _password = TextEditingController();
  bool _obscure = true;

  @override
  void dispose() {
    _identifier.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _login() =>
      submit(() => ref.read(sessionProvider.notifier).login(_identifier.text.trim(), _password.text));

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: TmColors.surface,
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Form(
                key: formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Center(
                      child: ClipOval(
                        child: Image.asset('assets/images/logo.png', height: 150, semanticLabel: 'Logo TAXI MANAGER'),
                      ),
                    ),
                    const SizedBox(height: 8),
                    const Text(
                      Env.tagline,
                      textAlign: TextAlign.center,
                      style: TextStyle(color: TmColors.textMuted, fontWeight: FontWeight.w500),
                    ),
                    const SizedBox(height: 28),
                    Text('Heureux de vous revoir !', style: Theme.of(context).textTheme.headlineSmall),
                    const SizedBox(height: 4),
                    const Text(
                      'Connectez-vous à votre espace chauffeur ou gestionnaire.',
                      style: TextStyle(color: TmColors.textMuted),
                    ),
                    const SizedBox(height: 24),
                    ?errorBanner(),
                    TextFormField(
                      controller: _identifier,
                      keyboardType: TextInputType.emailAddress,
                      autofillHints: const [AutofillHints.username],
                      textInputAction: TextInputAction.next,
                      decoration: InputDecoration(
                        labelText: 'E-mail ou téléphone',
                        prefixIcon: const Icon(Icons.mail_outline),
                        errorText: fieldError('identifier'),
                      ),
                      validator: (v) => (v == null || v.trim().isEmpty) ? 'Identifiant obligatoire' : null,
                    ),
                    const SizedBox(height: 14),
                    TextFormField(
                      controller: _password,
                      obscureText: _obscure,
                      autofillHints: const [AutofillHints.password],
                      onFieldSubmitted: (_) => _login(),
                      decoration: InputDecoration(
                        labelText: 'Mot de passe',
                        prefixIcon: const Icon(Icons.lock_outline),
                        suffixIcon: IconButton(
                          tooltip: _obscure ? 'Afficher le mot de passe' : 'Masquer le mot de passe',
                          icon: Icon(_obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined),
                          onPressed: () => setState(() => _obscure = !_obscure),
                        ),
                      ),
                      validator: (v) => (v == null || v.isEmpty) ? 'Mot de passe obligatoire' : null,
                    ),
                    Align(
                      alignment: Alignment.centerRight,
                      child: TextButton(
                        onPressed: () => showDialog<void>(
                          context: context,
                          builder: (context) => AlertDialog(
                            title: const Text('Mot de passe oublié'),
                            content: const Text(
                              'Demandez au propriétaire de la flotte de réinitialiser votre mot de passe depuis son espace.',
                            ),
                            actions: [
                              TextButton(onPressed: () => Navigator.pop(context), child: const Text('Compris')),
                            ],
                          ),
                        ),
                        child: const Text('Mot de passe oublié ?'),
                      ),
                    ),
                    const SizedBox(height: 8),
                    PrimaryButton(
                      label: 'Se connecter',
                      icon: Icons.arrow_forward,
                      loading: loading,
                      onPressed: _login,
                    ),
                    const SizedBox(height: 32),
                    const Text(
                      'TAXI MANAGER · Flotte & Revenus',
                      textAlign: TextAlign.center,
                      style: TextStyle(color: TmColors.textMuted, fontSize: 12),
                    ),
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
