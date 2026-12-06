<?php

namespace App\Domain\Staff\Support;

/** Staff roles from the CFG3-05 / FR-ADM-06 matrix (docs/planning/07 §3). Permissions arrive in IW-020. */
enum StaffRole: string
{
    case ContentEditor = 'content_editor';
    case Publisher = 'publisher';
    case Verifier = 'verifier';
    case Moderator = 'moderator';
    case SupportAgent = 'support_agent';
    case DisputesOfficer = 'disputes_officer';
    case FinancePreparer = 'finance_preparer';
    case FinanceApprover = 'finance_approver';
    case Analyst = 'analyst';
    case TechnicalOperator = 'technical_operator';
    case SecurityAdmin = 'security_admin';
    case SuperAdmin = 'super_admin';
}
