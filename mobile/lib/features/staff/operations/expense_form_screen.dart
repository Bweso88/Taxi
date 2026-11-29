import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';

import '../../../core/format/formatters.dart';
import '../../../core/widgets/form_widgets.dart';
import '../../../core/widgets/ui.dart';
import '../../auth/application/session_controller.dart';
import '../../shared/models.dart';
import '../../shared/staff_repository.dart';
import '../shell/staff_providers.dart';

/// Saisie d'une dépense (affectée à un véhicule ou générale), avec justificatif photo.
class ExpenseFormScreen extends ConsumerStatefulWidget {
  const ExpenseFormScreen({super.key, this.vehicleId});

  final int? vehicleId;

  @override
  ConsumerState<ExpenseFormScreen> createState() => _ExpenseFormScreenState();
}

class _ExpenseFormScreenState extends ConsumerState<ExpenseFormScreen> with ApiFormState {
  final _label = TextEditingController();
  final _amount = TextEditingController();
  final _liters = TextEditingController();
  final _unitPrice = TextEditingController();
  final _supplier = TextEditingController();
  final _comment = TextEditingController();
  DateTime _date = DateTime.now();
  int? _vehicleId;
  int? _categoryId;
  String? _receiptPath;

  @override
  void initState() {
    super.initState();
    _vehicleId = widget.vehicleId;
  }

  Future<void> _save() async {
    String? text(TextEditingController c) => c.text.trim().isEmpty ? null : c.text.trim();
    final ok = await submit(() async {
      await ref.read(staffRepositoryProvider).recordExpense({
        'date': isoDate(_date),
        'vehicle_id': _vehicleId,
        'expense_category_id': _categoryId,
        'label': text(_label),
        'amount': parseIntOrNull(_amount.text),
        'liters': parseDoubleOrNull(_liters.text),
        'unit_price': parseIntOrNull(_unitPrice.text),
        'supplier': text(_supplier),
        'comment': text(_comment),
      }, receiptPath: _receiptPath);
    });
    if (ok && mounted) {
      refreshFinancialData(ref);
      final admin = ref.read(sessionProvider).value?.isAdmin ?? false;
      showSuccess(context, admin ? 'Dépense enregistrée' : 'Dépense enregistrée, en attente de validation');
      context.pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    final vehicles = ref.watch(vehiclesProvider).value ?? const <Vehicle>[];
    final categories = ref.watch(expenseCategoriesProvider).value ?? const <ExpenseCategory>[];
    final category = categories.where((c) => c.id == _categoryId).firstOrNull;
    final isFuel = category?.group == 'fuel';
    final liters = parseDoubleOrNull(_liters.text);
    final unit = parseIntOrNull(_unitPrice.text);

    return FormPage(
      title: 'Nouvelle dépense',
      formKey: formKey,
      children: [
        ?errorBanner(),
        DateField(
          label: 'Date *',
          value: _date,
          errorText: fieldError('date'),
          onChanged: (d) => setState(() => _date = d),
        ),
        DropdownButtonFormField<int?>(
          isExpanded: true,
          initialValue: _vehicleId,
          decoration: InputDecoration(labelText: 'Véhicule', errorText: fieldError('vehicle_id')),
          items: [
            const DropdownMenuItem(value: null, child: Text('Dépense générale (aucun véhicule)')),
            for (final v in vehicles) DropdownMenuItem(value: v.id, child: Text('${v.plateNumber} · ${v.label}')),
          ],
          onChanged: (v) => setState(() => _vehicleId = v),
        ),
        DropdownButtonFormField<int>(
          isExpanded: true,
          initialValue: _categoryId,
          decoration: InputDecoration(labelText: 'Catégorie *', errorText: fieldError('expense_category_id')),
          items: [
            for (final c in categories) DropdownMenuItem(value: c.id, child: Text('${c.groupLabel} · ${c.name}')),
          ],
          validator: (v) => v == null ? 'Choisissez une catégorie' : null,
          onChanged: (v) => setState(() => _categoryId = v),
        ),
        TextFormField(
          controller: _label,
          decoration: const InputDecoration(labelText: 'Désignation', hintText: 'Par défaut : la catégorie'),
        ),
        if (isFuel)
          Row(
            children: [
              Expanded(
                child: NumberField(
                  controller: _liters,
                  label: 'Quantité',
                  suffix: 'L',
                  decimal: true,
                  errorText: fieldError('liters'),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: NumberField(
                  controller: _unitPrice,
                  label: 'Prix au litre',
                  suffix: 'FCFA',
                  errorText: fieldError('unit_price'),
                ),
              ),
            ],
          ),
        AmountField(
          controller: _amount,
          label: isFuel ? 'Montant (calculé si vide)' : 'Montant *',
          required: !isFuel,
          errorText: fieldError('amount'),
          helper: isFuel && liters != null && unit != null ? 'Calcul : ${fcfa((liters * unit).round())}' : null,
        ),
        TextFormField(
          controller: _supplier,
          decoration: const InputDecoration(labelText: 'Fournisseur'),
        ),
        OutlinedButton.icon(
          onPressed: () async {
            final file = await ImagePicker().pickImage(source: ImageSource.camera, maxWidth: 1600, imageQuality: 75);
            if (file != null) setState(() => _receiptPath = file.path);
          },
          icon: const Icon(Icons.receipt_long_outlined),
          label: Text(_receiptPath == null ? 'Photographier le justificatif' : 'Justificatif ajouté ✓'),
        ),
        TextFormField(
          controller: _comment,
          maxLines: 2,
          decoration: const InputDecoration(labelText: 'Commentaire'),
        ),
        PrimaryButton(label: 'Enregistrer la dépense', icon: Icons.check, loading: loading, onPressed: _save),
      ],
    );
  }
}
