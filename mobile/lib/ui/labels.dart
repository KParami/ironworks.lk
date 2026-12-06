import '../l10n/app_localizations.dart';

/// Translated names for machine codes coming from the API (codes are never shown raw when a name exists).
String orgRoleName(AppLocalizations t, String code) => switch (code) {
      'owner' => t.roleOwner,
      'manager' => t.roleManager,
      'quotation_staff' => t.roleQuotationStaff,
      'supervisor' => t.roleSupervisor,
      'delivery_staff' => t.roleDeliveryStaff,
      _ => code,
    };

String actorRoleName(AppLocalizations t, String code) => switch (code) {
      'CUSTOMER' => t.roleNameCustomer,
      'SERVICE_PROVIDER' => t.roleNameServiceProvider,
      'TOOL_RENTAL_PROVIDER' => t.roleNameToolRental,
      'LABOUR_PROVIDER' => t.roleNameLabour,
      'MATERIAL_SUPPLIER' => t.roleNameMaterials,
      'PROPERTY_PROVIDER' => t.roleNameProperty,
      'EMPLOYER' => t.roleNameEmployer,
      _ => code,
    };

String roleStatusName(AppLocalizations t, String status) => status == 'active' ? t.roleActive : t.rolePending;

const List<String> invitableOrgRoles = ['manager', 'quotation_staff', 'supervisor', 'delivery_staff', 'owner'];
