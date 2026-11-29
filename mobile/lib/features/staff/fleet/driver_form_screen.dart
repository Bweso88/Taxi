import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/format/formatters.dart';
import '../../../core/theme/tm_colors.dart';
import '../../../core/widgets/form_widgets.dart';
import '../../../core/widgets/ui.dart';
import '../../shared/staff_repository.dart';
import '../shell/staff_providers.dart';
import 'driver_detail_screen.dart';

/// Création / modification d'un chauffeur et de son accès à l'application (propriétaire).
class DriverFormScreen extends ConsumerStatefulWidget {
  const DriverFormScreen({super.key, this.driverId});

  final int? driverId;

  @override
  ConsumerState<DriverFormScreen> createState() => _DriverFormScreenState();
}

class _DriverFormScreenState extends ConsumerState<DriverFormScreen> with ApiFormState {
  final _first = TextEditingController();
  final _last = TextEditingController();
  final _phone = TextEditingController();
  final _address = TextEditingController();
  final _idNumber = TextEditingController();
  final _license = TextEditingController();
  final _rate = TextEditingController();
  final _account = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  DateTime? _licenseExpires;
  DateTime? _hiredOn;
  String? _paymentMethod;
  String _status = 'active';
  bool _hasAccount = false;
  bool _loaded = false;

  bool get _editing => widget.driverId != null;

  @override
  void initState() {
    super.initState();
    if (_editing) _load();
  }

  Future<void> _load() async {
    final d = await ref.read(staffRepositoryProvider).driver(widget.driverId!);
    if (!mounted) return;
    setState(() {
      _first.text = d.firstName;
      _last.text = d.lastName;
      _phone.text = d.phone;
      _address.text = d.address ?? '';
      _idNumber.text = d.idNumber ?? '';
      _license.text = d.licenseNumber ?? '';
      _rate.text = d.hasCustomRate ? d.commissionRate.toString() : '';
      _account.text = d.paymentAccount ?? '';
      _email.text = d.email ?? '';
      _licenseExpires = parseDate(d.licenseExpiresOn);
      _hiredOn = parseDate(d.hiredOn);
      _paymentMethod = d.paymentMethod;
      _status = d.status;
      _hasAccount = d.hasAccount;
      _loaded = true;
    });
  }

  Future<void> _save() async {
    String? text(TextEditingController c) => c.text.trim().isEmpty ? null : c.text.trim();
    final ok = await submit(() async {
      await ref.read(staffRepositoryProvider).saveDriver({
        'first_name': _first.text.trim(),
        'last_name': _last.text.trim(),
        'phone': _phone.text.trim(),
        'address': text(_address),
        'id_number': text(_idNumber),
        'license_number': text(_license),
        'license_expires_on': _licenseExpires == null ? null : isoDate(_licenseExpires!),
        'hired_on': _hiredOn == null ? null : isoDate(_hiredOn!),
        'commission_rate': parseDoubleOrNull(_rate.text),
        'payment_method': _paymentMethod,
        'payment_account': text(_account),
        'email': text(_email),
        'password': text(_password),
        if (_editing) 'status': _status,
      }, id: widget.driverId);
    });
    if (ok && mounted) {
      ref.invalidate(driversProvider);
      if (_editing) ref.invalidate(driverSheetProvider(widget.driverId!));
      showSuccess(context, _editing ? 'Chauffeur mis à jour' : 'Chauffeur ajouté');
      context.pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_editing && !_loaded) return const Scaffold(body: Center(child: CircularProgressIndicator()));
    String? req(String? v) => (v == null || v.trim().isEmpty) ? 'Champ obligatoire' : null;

    return FormPage(
      title: _editing ? 'Modifier le chauffeur' : 'Nouveau chauffeur',
      formKey: formKey,
      children: [
        ?errorBanner(),
        Row(
          children: [
            Expanded(
              child: TextFormField(
                controller: _first,
                decoration: InputDecoration(labelText: 'Prénom *', errorText: fieldError('first_name')),
                validator: req,
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: TextFormField(
                controller: _last,
                decoration: InputDecoration(labelText: 'Nom *', errorText: fieldError('last_name')),
                validator: req,
              ),
            ),
          ],
        ),
        TextFormField(
          controller: _phone,
          keyboardType: TextInputType.phone,
          decoration: InputDecoration(labelText: 'Téléphone *', hintText: '+242 06 …', errorText: fieldError('phone')),
          validator: req,
        ),
        TextFormField(
          controller: _address,
          decoration: const InputDecoration(labelText: 'Adresse'),
        ),
        TextFormField(
          controller: _idNumber,
          decoration: const InputDecoration(labelText: "N° de pièce d'identité"),
        ),
        TextFormField(
          controller: _license,
          decoration: const InputDecoration(labelText: 'N° de permis'),
        ),
        DateField(
          label: 'Expiration du permis',
          value: _licenseExpires,
          lastDate: DateTime(DateTime.now().year + 15),
          onChanged: (d) => setState(() => _licenseExpires = d),
        ),
        DateField(label: 'Date de recrutement', value: _hiredOn, onChanged: (d) => setState(() => _hiredOn = d)),
        NumberField(
          controller: _rate,
          label: 'Taux de commission (vide = taux par défaut)',
          suffix: '%',
          decimal: true,
          errorText: fieldError('commission_rate'),
        ),
        DropdownButtonFormField<String?>(
          isExpanded: true,
          initialValue: _paymentMethod,
          decoration: const InputDecoration(labelText: 'Mode de paiement'),
          items: const [
            DropdownMenuItem(value: null, child: Text('Non précisé')),
            DropdownMenuItem(value: 'cash', child: Text('Espèces')),
            DropdownMenuItem(value: 'mtn_momo', child: Text('MTN Mobile Money')),
            DropdownMenuItem(value: 'airtel_money', child: Text('Airtel Money')),
            DropdownMenuItem(value: 'bank_transfer', child: Text('Virement bancaire')),
          ],
          onChanged: (v) => setState(() => _paymentMethod = v),
        ),
        TextFormField(
          controller: _account,
          decoration: const InputDecoration(labelText: 'Numéro du compte de paiement'),
        ),
        if (_editing)
          DropdownButtonFormField<String>(
            isExpanded: true,
            initialValue: _status,
            decoration: const InputDecoration(labelText: 'Statut'),
            items: const [
              DropdownMenuItem(value: 'active', child: Text('Actif')),
              DropdownMenuItem(value: 'suspended', child: Text('Suspendu')),
              DropdownMenuItem(value: 'inactive', child: Text('Parti')),
            ],
            onChanged: (v) => setState(() => _status = v ?? 'active'),
          ),
        const Divider(),
        const Text("Accès à l'application chauffeur", style: TextStyle(fontWeight: FontWeight.w600)),
        Text(
          _hasAccount
              ? 'Le chauffeur se connecte avec son téléphone. Saisissez un nouveau mot de passe pour le réinitialiser.'
              : 'Définissez un mot de passe pour que le chauffeur puisse se connecter avec son téléphone.',
          style: const TextStyle(color: TmColors.textMuted, fontSize: 13),
        ),
        TextFormField(
          controller: _email,
          keyboardType: TextInputType.emailAddress,
          decoration: InputDecoration(labelText: 'E-mail (facultatif)', errorText: fieldError('email')),
        ),
        TextFormField(
          controller: _password,
          obscureText: true,
          decoration: InputDecoration(
            labelText: _hasAccount ? 'Nouveau mot de passe' : 'Mot de passe (8 caractères min.)',
            errorText: fieldError('password'),
          ),
        ),
        PrimaryButton(label: 'Enregistrer', loading: loading, onPressed: _save),
      ],
    );
  }
}
