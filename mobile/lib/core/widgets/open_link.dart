import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import 'ui.dart';

/// Ouvre un lien signé (reçu PDF, rapport) dans le navigateur ou la visionneuse du téléphone.
Future<void> openSignedLink(BuildContext context, Future<String> Function() fetchUrl) async {
  try {
    final url = await fetchUrl();
    final ok = await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
    if (!ok && context.mounted) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text("Impossible d'ouvrir le document.")));
    }
  } catch (e) {
    if (context.mounted) showError(context, e);
  }
}
