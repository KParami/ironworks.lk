import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';

String unitName(AppLocalizations t, String? u) => switch (u) {
      'piece' => t.unitPiece,
      'kg' => 'kg',
      'ton' => t.unitTon,
      'bag' => t.unitBag,
      'sheet' => t.unitSheet,
      'length' => t.unitLength,
      'm' => 'm',
      'm2' => 'm²',
      'm3' => 'm³',
      'litre' => t.unitLitre,
      'box' => t.unitBox,
      'roll' => t.unitRoll,
      'set' => t.unitSet,
      'cube' => t.unitCube,
      _ => u ?? '',
    };

String attributeName(AppLocalizations t, String k) => switch (k) {
      'size' => t.attrSize,
      'thickness' => t.attrThickness,
      'grade' => t.attrGrade,
      'colour' => t.attrColour,
      'length' => t.attrLength,
      'weight' => t.attrWeight,
      _ => t.attrStandard,
    };

String orderStatusName(AppLocalizations t, String? s) => switch (s) {
      'placed' => t.matStatusPlaced,
      'confirmed' => t.matStatusConfirmed,
      'preparing' => t.matStatusPreparing,
      'ready' => t.matStatusReady,
      'dispatched' => t.matStatusDispatched,
      'delivered' => t.matStatusDelivered,
      'disputed' => t.matStatusDisputed,
      'completed' => t.matStatusCompleted,
      'cancelled' => t.matStatusCancelled,
      'declined' => t.matStatusDeclined,
      'expired' => t.matStatusExpired,
      _ => s ?? '',
    };

String stockStatusName(AppLocalizations t, String? s) => switch (s) {
      'in_stock' => t.stockIn,
      'low' => t.stockLow,
      'out' => t.stockOut,
      _ => t.askForPrice,
    };

String issueKindName(AppLocalizations t, String? s) => switch (s) {
      'wrong' => t.issueWrong,
      'damaged' => t.issueDamaged,
      'missing' => t.issueMissing,
      'quality' => t.issueQuality,
      _ => t.chargeOther,
    };

String issueWantsName(AppLocalizations t, String? s) => switch (s) {
      'replacement' => t.wantsReplacement,
      'refund' => t.wantsRefund,
      'return' => t.wantsReturn,
      _ => t.chargeOther,
    };

/// "LKR 2,450.50 / length" or "Ask for price".
String productPrice(AppLocalizations t, Map<String, dynamic> p) =>
    p['pricing'] == 'fixed' ? 'LKR ${formatLkr(p['price'] as String?)} / ${unitName(t, p['unit'] as String?)}' : t.askForPrice;
