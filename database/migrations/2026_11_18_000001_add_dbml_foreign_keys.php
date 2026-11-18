<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->foreign('company_id', 'branches_company_id_foreign')->references('id')->on('companies');
        });
        Schema::table('departments', function (Blueprint $table) {
            $table->foreign('company_id', 'departments_company_id_foreign')->references('id')->on('companies');
        });
        Schema::table('areas', function (Blueprint $table) {
            $table->foreign('department_id', 'areas_department_id_foreign')->references('id')->on('departments');
        });
        Schema::table('positions', function (Blueprint $table) {
            $table->foreign('company_id', 'positions_company_id_foreign')->references('id')->on('companies');
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->foreign('company_id', 'employees_company_id_foreign')->references('id')->on('companies');
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->foreign('user_id', 'employees_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('employment_contracts', function (Blueprint $table) {
            $table->foreign('employee_id', 'employment_contracts_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('employee_assignments', function (Blueprint $table) {
            $table->foreign('employee_id', 'employee_assignments_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('employee_assignments', function (Blueprint $table) {
            $table->foreign('branch_id', 'employee_assignments_branch_id_foreign')->references('id')->on('branches');
        });
        Schema::table('employee_assignments', function (Blueprint $table) {
            $table->foreign('department_id', 'employee_assignments_department_id_foreign')->references('id')->on('departments');
        });
        Schema::table('employee_assignments', function (Blueprint $table) {
            $table->foreign('area_id', 'employee_assignments_area_id_foreign')->references('id')->on('areas');
        });
        Schema::table('employee_assignments', function (Blueprint $table) {
            $table->foreign('position_id', 'employee_assignments_position_id_foreign')->references('id')->on('positions');
        });
        Schema::table('employee_assignments', function (Blueprint $table) {
            $table->foreign('supervisor_employee_id', 'employee_assignments_supervisor_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('salary_history', function (Blueprint $table) {
            $table->foreign('employee_id', 'salary_history_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('salary_history', function (Blueprint $table) {
            $table->foreign('contract_id', 'salary_history_contract_id_foreign')->references('id')->on('employment_contracts');
        });
        Schema::table('salary_history', function (Blueprint $table) {
            $table->foreign('approved_by_user_id', 'salary_history_approved_by_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('employee_bank_accounts', function (Blueprint $table) {
            $table->foreign('employee_id', 'employee_bank_accounts_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('company_institution_registrations', function (Blueprint $table) {
            $table->foreign('company_id', 'company_institution_registrations_company_id_foreign')->references('id')->on('companies');
        });
        Schema::table('company_institution_registrations', function (Blueprint $table) {
            $table->foreign('branch_id', 'company_institution_registrations_branch_id_foreign')->references('id')->on('branches');
        });
        Schema::table('company_institution_registrations', function (Blueprint $table) {
            $table->foreign('institution_id', 'company_institution_registrations_institution_id_foreign')->references('id')->on('institutions');
        });
        Schema::table('employee_affiliations', function (Blueprint $table) {
            $table->foreign('employee_id', 'employee_affiliations_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('employee_affiliations', function (Blueprint $table) {
            $table->foreign('institution_id', 'employee_affiliations_institution_id_foreign')->references('id')->on('institutions');
        });
        Schema::table('institution_catalog_values', function (Blueprint $table) {
            $table->foreign('institution_id', 'institution_catalog_values_institution_id_foreign')->references('id')->on('institutions');
        });
        Schema::table('employee_insurance_periods', function (Blueprint $table) {
            $table->foreign('employee_id', 'employee_insurance_periods_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('employee_insurance_periods', function (Blueprint $table) {
            $table->foreign('institution_id', 'employee_insurance_periods_institution_id_foreign')->references('id')->on('institutions');
        });
        Schema::table('employee_novelties', function (Blueprint $table) {
            $table->foreign('employee_id', 'employee_novelties_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('employee_novelties', function (Blueprint $table) {
            $table->foreign('institution_id', 'employee_novelties_institution_id_foreign')->references('id')->on('institutions');
        });
        Schema::table('employee_novelties', function (Blueprint $table) {
            $table->foreign('official_catalog_value_id', 'employee_novelties_official_catalog_value_id_foreign')->references('id')->on('institution_catalog_values');
        });
        Schema::table('work_schedules', function (Blueprint $table) {
            $table->foreign('company_id', 'work_schedules_company_id_foreign')->references('id')->on('companies');
        });
        Schema::table('work_schedule_days', function (Blueprint $table) {
            $table->foreign('schedule_id', 'work_schedule_days_schedule_id_foreign')->references('id')->on('work_schedules');
        });
        Schema::table('employee_schedule_assignments', function (Blueprint $table) {
            $table->foreign('employee_id', 'employee_schedule_assignments_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('employee_schedule_assignments', function (Blueprint $table) {
            $table->foreign('schedule_id', 'employee_schedule_assignments_schedule_id_foreign')->references('id')->on('work_schedules');
        });
        Schema::table('non_working_days', function (Blueprint $table) {
            $table->foreign('company_id', 'non_working_days_company_id_foreign')->references('id')->on('companies');
        });
        Schema::table('non_working_days', function (Blueprint $table) {
            $table->foreign('branch_id', 'non_working_days_branch_id_foreign')->references('id')->on('branches');
        });
        Schema::table('leave_policies', function (Blueprint $table) {
            $table->foreign('company_id', 'leave_policies_company_id_foreign')->references('id')->on('companies');
        });
        Schema::table('vacation_entitlement_tiers', function (Blueprint $table) {
            $table->foreign('policy_id', 'vacation_entitlement_tiers_policy_id_foreign')->references('id')->on('leave_policies');
        });
        Schema::table('employee_leave_policies', function (Blueprint $table) {
            $table->foreign('employee_id', 'employee_leave_policies_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('employee_leave_policies', function (Blueprint $table) {
            $table->foreign('policy_id', 'employee_leave_policies_policy_id_foreign')->references('id')->on('leave_policies');
        });
        Schema::table('leave_request_types', function (Blueprint $table) {
            $table->foreign('company_id', 'leave_request_types_company_id_foreign')->references('id')->on('companies');
        });
        Schema::table('leave_reasons', function (Blueprint $table) {
            $table->foreign('request_type_id', 'leave_reasons_request_type_id_foreign')->references('id')->on('leave_request_types');
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->foreign('employee_id', 'leave_requests_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->foreign('request_type_id', 'leave_requests_request_type_id_foreign')->references('id')->on('leave_request_types');
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->foreign('reason_id', 'leave_requests_reason_id_foreign')->references('id')->on('leave_reasons');
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->foreign('approver_employee_id', 'leave_requests_approver_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->foreign('submitted_by_user_id', 'leave_requests_submitted_by_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('leave_request_days', function (Blueprint $table) {
            $table->foreign('request_id', 'leave_request_days_request_id_foreign')->references('id')->on('leave_requests');
        });
        Schema::table('leave_request_days', function (Blueprint $table) {
            $table->foreign('schedule_assignment_id', 'leave_request_days_schedule_assignment_id_foreign')->references('id')->on('employee_schedule_assignments');
        });
        Schema::table('leave_approval_actions', function (Blueprint $table) {
            $table->foreign('request_id', 'leave_approval_actions_request_id_foreign')->references('id')->on('leave_requests');
        });
        Schema::table('leave_approval_actions', function (Blueprint $table) {
            $table->foreign('actor_user_id', 'leave_approval_actions_actor_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('vacation_grants', function (Blueprint $table) {
            $table->foreign('employee_id', 'vacation_grants_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('vacation_grants', function (Blueprint $table) {
            $table->foreign('policy_id', 'vacation_grants_policy_id_foreign')->references('id')->on('leave_policies');
        });
        Schema::table('vacation_grants', function (Blueprint $table) {
            $table->foreign('policy_tier_id', 'vacation_grants_policy_tier_id_foreign')->references('id')->on('vacation_entitlement_tiers');
        });
        Schema::table('vacation_ledger', function (Blueprint $table) {
            $table->foreign('employee_id', 'vacation_ledger_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('vacation_ledger', function (Blueprint $table) {
            $table->foreign('grant_id', 'vacation_ledger_grant_id_foreign')->references('id')->on('vacation_grants');
        });
        Schema::table('vacation_ledger', function (Blueprint $table) {
            $table->foreign('request_id', 'vacation_ledger_request_id_foreign')->references('id')->on('leave_requests');
        });
        Schema::table('vacation_ledger', function (Blueprint $table) {
            $table->foreign('request_day_id', 'vacation_ledger_request_day_id_foreign')->references('id')->on('leave_request_days');
        });
        Schema::table('vacation_ledger', function (Blueprint $table) {
            $table->foreign('import_row_id', 'vacation_ledger_import_row_id_foreign')->references('id')->on('import_rows');
        });
        Schema::table('vacation_ledger', function (Blueprint $table) {
            $table->foreign('reversed_entry_id', 'vacation_ledger_reversed_entry_id_foreign')->references('id')->on('vacation_ledger');
        });
        Schema::table('vacation_ledger', function (Blueprint $table) {
            $table->foreign('actor_user_id', 'vacation_ledger_actor_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('import_batches', function (Blueprint $table) {
            $table->foreign('company_id', 'import_batches_company_id_foreign')->references('id')->on('companies');
        });
        Schema::table('import_batches', function (Blueprint $table) {
            $table->foreign('actor_user_id', 'import_batches_actor_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('import_rows', function (Blueprint $table) {
            $table->foreign('batch_id', 'import_rows_batch_id_foreign')->references('id')->on('import_batches');
        });
        Schema::table('biometric_devices', function (Blueprint $table) {
            $table->foreign('branch_id', 'biometric_devices_branch_id_foreign')->references('id')->on('branches');
        });
        Schema::table('employee_biometric_ids', function (Blueprint $table) {
            $table->foreign('employee_id', 'employee_biometric_ids_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('employee_biometric_ids', function (Blueprint $table) {
            $table->foreign('device_id', 'employee_biometric_ids_device_id_foreign')->references('id')->on('biometric_devices');
        });
        Schema::table('attendance_events', function (Blueprint $table) {
            $table->foreign('import_row_id', 'attendance_events_import_row_id_foreign')->references('id')->on('import_rows');
        });
        Schema::table('attendance_events', function (Blueprint $table) {
            $table->foreign('device_id', 'attendance_events_device_id_foreign')->references('id')->on('biometric_devices');
        });
        Schema::table('attendance_events', function (Blueprint $table) {
            $table->foreign('employee_id', 'attendance_events_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('attendance_days', function (Blueprint $table) {
            $table->foreign('employee_id', 'attendance_days_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('attendance_days', function (Blueprint $table) {
            $table->foreign('schedule_assignment_id', 'attendance_days_schedule_assignment_id_foreign')->references('id')->on('employee_schedule_assignments');
        });
        Schema::table('attendance_incidents', function (Blueprint $table) {
            $table->foreign('attendance_day_id', 'attendance_incidents_attendance_day_id_foreign')->references('id')->on('attendance_days');
        });
        Schema::table('attendance_reviews', function (Blueprint $table) {
            $table->foreign('incident_id', 'attendance_reviews_incident_id_foreign')->references('id')->on('attendance_incidents');
        });
        Schema::table('attendance_reviews', function (Blueprint $table) {
            $table->foreign('reviewer_user_id', 'attendance_reviews_reviewer_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('payroll_periods', function (Blueprint $table) {
            $table->foreign('company_id', 'payroll_periods_company_id_foreign')->references('id')->on('companies');
        });
        Schema::table('payroll_periods', function (Blueprint $table) {
            $table->foreign('closed_by_user_id', 'payroll_periods_closed_by_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->foreign('period_id', 'payroll_runs_period_id_foreign')->references('id')->on('payroll_periods');
        });
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->foreign('generated_by_user_id', 'payroll_runs_generated_by_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->foreign('approved_by_user_id', 'payroll_runs_approved_by_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('payroll_concepts', function (Blueprint $table) {
            $table->foreign('company_id', 'payroll_concepts_company_id_foreign')->references('id')->on('companies');
        });
        Schema::table('payroll_concept_rules', function (Blueprint $table) {
            $table->foreign('concept_id', 'payroll_concept_rules_concept_id_foreign')->references('id')->on('payroll_concepts');
        });
        Schema::table('employee_recurring_concepts', function (Blueprint $table) {
            $table->foreign('employee_id', 'employee_recurring_concepts_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('employee_recurring_concepts', function (Blueprint $table) {
            $table->foreign('concept_id', 'employee_recurring_concepts_concept_id_foreign')->references('id')->on('payroll_concepts');
        });
        Schema::table('payroll_adjustments', function (Blueprint $table) {
            $table->foreign('period_id', 'payroll_adjustments_period_id_foreign')->references('id')->on('payroll_periods');
        });
        Schema::table('payroll_adjustments', function (Blueprint $table) {
            $table->foreign('employee_id', 'payroll_adjustments_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('payroll_adjustments', function (Blueprint $table) {
            $table->foreign('concept_id', 'payroll_adjustments_concept_id_foreign')->references('id')->on('payroll_concepts');
        });
        Schema::table('payroll_adjustments', function (Blueprint $table) {
            $table->foreign('created_by_user_id', 'payroll_adjustments_created_by_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('payroll_adjustments', function (Blueprint $table) {
            $table->foreign('approved_by_user_id', 'payroll_adjustments_approved_by_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->foreign('run_id', 'payroll_items_run_id_foreign')->references('id')->on('payroll_runs');
        });
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->foreign('employee_id', 'payroll_items_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('payroll_item_lines', function (Blueprint $table) {
            $table->foreign('payroll_item_id', 'payroll_item_lines_payroll_item_id_foreign')->references('id')->on('payroll_items');
        });
        Schema::table('payroll_item_lines', function (Blueprint $table) {
            $table->foreign('concept_id', 'payroll_item_lines_concept_id_foreign')->references('id')->on('payroll_concepts');
        });
        Schema::table('payroll_item_lines', function (Blueprint $table) {
            $table->foreign('concept_rule_id', 'payroll_item_lines_concept_rule_id_foreign')->references('id')->on('payroll_concept_rules');
        });
        Schema::table('payroll_item_attendance', function (Blueprint $table) {
            $table->foreign('payroll_item_id', 'payroll_item_attendance_payroll_item_id_foreign')->references('id')->on('payroll_items');
        });
        Schema::table('payroll_item_attendance', function (Blueprint $table) {
            $table->foreign('attendance_day_id', 'payroll_item_attendance_attendance_day_id_foreign')->references('id')->on('attendance_days');
        });
        Schema::table('payroll_documents', function (Blueprint $table) {
            $table->foreign('payroll_item_id', 'payroll_documents_payroll_item_id_foreign')->references('id')->on('payroll_items');
        });
        Schema::table('legal_obligation_types', function (Blueprint $table) {
            $table->foreign('institution_id', 'legal_obligation_types_institution_id_foreign')->references('id')->on('institutions');
        });
        Schema::table('legal_obligation_types', function (Blueprint $table) {
            $table->foreign('payroll_concept_id', 'legal_obligation_types_payroll_concept_id_foreign')->references('id')->on('payroll_concepts');
        });
        Schema::table('legal_rate_versions', function (Blueprint $table) {
            $table->foreign('obligation_type_id', 'legal_rate_versions_obligation_type_id_foreign')->references('id')->on('legal_obligation_types');
        });
        Schema::table('legal_rate_versions', function (Blueprint $table) {
            $table->foreign('approved_by_user_id', 'legal_rate_versions_approved_by_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('payroll_contributions', function (Blueprint $table) {
            $table->foreign('payroll_item_id', 'payroll_contributions_payroll_item_id_foreign')->references('id')->on('payroll_items');
        });
        Schema::table('payroll_contributions', function (Blueprint $table) {
            $table->foreign('obligation_type_id', 'payroll_contributions_obligation_type_id_foreign')->references('id')->on('legal_obligation_types');
        });
        Schema::table('payroll_contributions', function (Blueprint $table) {
            $table->foreign('rate_version_id', 'payroll_contributions_rate_version_id_foreign')->references('id')->on('legal_rate_versions');
        });
        Schema::table('payroll_contributions', function (Blueprint $table) {
            $table->foreign('payroll_item_line_id', 'payroll_contributions_payroll_item_line_id_foreign')->references('id')->on('payroll_item_lines');
        });
        Schema::table('f110_submissions', function (Blueprint $table) {
            $table->foreign('employee_id', 'f110_submissions_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('f110_submissions', function (Blueprint $table) {
            $table->foreign('period_id', 'f110_submissions_period_id_foreign')->references('id')->on('payroll_periods');
        });
        Schema::table('f110_submissions', function (Blueprint $table) {
            $table->foreign('reviewed_by_user_id', 'f110_submissions_reviewed_by_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('f110_submissions', function (Blueprint $table) {
            $table->foreign('supporting_document_id', 'f110_submissions_supporting_document_id_foreign')->references('id')->on('attached_documents');
        });
        Schema::table('rciva_monthly_results', function (Blueprint $table) {
            $table->foreign('payroll_item_id', 'rciva_monthly_results_payroll_item_id_foreign')->references('id')->on('payroll_items');
        });
        Schema::table('rciva_monthly_results', function (Blueprint $table) {
            $table->foreign('legal_rate_version_id', 'rciva_monthly_results_legal_rate_version_id_foreign')->references('id')->on('legal_rate_versions');
        });
        Schema::table('rciva_monthly_results', function (Blueprint $table) {
            $table->foreign('f110_submission_id', 'rciva_monthly_results_f110_submission_id_foreign')->references('id')->on('f110_submissions');
        });
        Schema::table('report_definitions', function (Blueprint $table) {
            $table->foreign('institution_id', 'report_definitions_institution_id_foreign')->references('id')->on('institutions');
        });
        Schema::table('report_template_versions', function (Blueprint $table) {
            $table->foreign('report_definition_id', 'report_template_versions_report_definition_id_foreign')->references('id')->on('report_definitions');
        });
        Schema::table('report_template_versions', function (Blueprint $table) {
            $table->foreign('approved_by_user_id', 'report_template_versions_approved_by_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('report_template_fields', function (Blueprint $table) {
            $table->foreign('template_version_id', 'report_template_fields_template_version_id_foreign')->references('id')->on('report_template_versions');
        });
        Schema::table('payroll_report_exports', function (Blueprint $table) {
            $table->foreign('payroll_run_id', 'payroll_report_exports_payroll_run_id_foreign')->references('id')->on('payroll_runs');
        });
        Schema::table('payroll_report_exports', function (Blueprint $table) {
            $table->foreign('report_definition_id', 'payroll_report_exports_report_definition_id_foreign')->references('id')->on('report_definitions');
        });
        Schema::table('payroll_report_exports', function (Blueprint $table) {
            $table->foreign('template_version_id', 'payroll_report_exports_template_version_id_foreign')->references('id')->on('report_template_versions');
        });
        Schema::table('payroll_report_exports', function (Blueprint $table) {
            $table->foreign('requested_by_user_id', 'payroll_report_exports_requested_by_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('payroll_report_export_rows', function (Blueprint $table) {
            $table->foreign('export_id', 'payroll_report_export_rows_export_id_foreign')->references('id')->on('payroll_report_exports');
        });
        Schema::table('payroll_report_export_rows', function (Blueprint $table) {
            $table->foreign('payroll_item_id', 'payroll_report_export_rows_payroll_item_id_foreign')->references('id')->on('payroll_items');
        });
        Schema::table('payroll_report_export_totals', function (Blueprint $table) {
            $table->foreign('export_id', 'payroll_report_export_totals_export_id_foreign')->references('id')->on('payroll_report_exports');
        });
        Schema::table('payroll_report_validation_issues', function (Blueprint $table) {
            $table->foreign('export_id', 'payroll_report_validation_issues_export_id_foreign')->references('id')->on('payroll_report_exports');
        });
        Schema::table('payroll_report_validation_issues', function (Blueprint $table) {
            $table->foreign('export_row_id', 'payroll_report_validation_issues_export_row_id_foreign')->references('id')->on('payroll_report_export_rows');
        });
        Schema::table('pay_stub_issues', function (Blueprint $table) {
            $table->foreign('payroll_item_id', 'pay_stub_issues_payroll_item_id_foreign')->references('id')->on('payroll_items');
        });
        Schema::table('pay_stub_issues', function (Blueprint $table) {
            $table->foreign('payroll_document_id', 'pay_stub_issues_payroll_document_id_foreign')->references('id')->on('payroll_documents');
        });
        Schema::table('pay_stub_issues', function (Blueprint $table) {
            $table->foreign('issued_by_user_id', 'pay_stub_issues_issued_by_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('pay_stub_issues', function (Blueprint $table) {
            $table->foreign('replaces_issue_id', 'pay_stub_issues_replaces_issue_id_foreign')->references('id')->on('pay_stub_issues');
        });
        Schema::table('institutional_submissions', function (Blueprint $table) {
            $table->foreign('export_id', 'institutional_submissions_export_id_foreign')->references('id')->on('payroll_report_exports');
        });
        Schema::table('institutional_submissions', function (Blueprint $table) {
            $table->foreign('institution_id', 'institutional_submissions_institution_id_foreign')->references('id')->on('institutions');
        });
        Schema::table('institutional_submissions', function (Blueprint $table) {
            $table->foreign('supporting_document_id', 'institutional_submissions_supporting_document_id_foreign')->references('id')->on('attached_documents');
        });
        Schema::table('institutional_submissions', function (Blueprint $table) {
            $table->foreign('recorded_by_user_id', 'institutional_submissions_recorded_by_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('attached_documents', function (Blueprint $table) {
            $table->foreign('employee_id', 'attached_documents_employee_id_foreign')->references('id')->on('employees');
        });
        Schema::table('attached_documents', function (Blueprint $table) {
            $table->foreign('leave_request_id', 'attached_documents_leave_request_id_foreign')->references('id')->on('leave_requests');
        });
        Schema::table('attached_documents', function (Blueprint $table) {
            $table->foreign('attendance_incident_id', 'attached_documents_attendance_incident_id_foreign')->references('id')->on('attendance_incidents');
        });
        Schema::table('attached_documents', function (Blueprint $table) {
            $table->foreign('uploaded_by_user_id', 'attached_documents_uploaded_by_user_id_foreign')->references('id')->on('users');
        });
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreign('actor_user_id', 'audit_logs_actor_user_id_foreign')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropForeign('audit_logs_actor_user_id_foreign');
        });
        Schema::table('attached_documents', function (Blueprint $table) {
            $table->dropForeign('attached_documents_uploaded_by_user_id_foreign');
        });
        Schema::table('attached_documents', function (Blueprint $table) {
            $table->dropForeign('attached_documents_attendance_incident_id_foreign');
        });
        Schema::table('attached_documents', function (Blueprint $table) {
            $table->dropForeign('attached_documents_leave_request_id_foreign');
        });
        Schema::table('attached_documents', function (Blueprint $table) {
            $table->dropForeign('attached_documents_employee_id_foreign');
        });
        Schema::table('institutional_submissions', function (Blueprint $table) {
            $table->dropForeign('institutional_submissions_recorded_by_user_id_foreign');
        });
        Schema::table('institutional_submissions', function (Blueprint $table) {
            $table->dropForeign('institutional_submissions_supporting_document_id_foreign');
        });
        Schema::table('institutional_submissions', function (Blueprint $table) {
            $table->dropForeign('institutional_submissions_institution_id_foreign');
        });
        Schema::table('institutional_submissions', function (Blueprint $table) {
            $table->dropForeign('institutional_submissions_export_id_foreign');
        });
        Schema::table('pay_stub_issues', function (Blueprint $table) {
            $table->dropForeign('pay_stub_issues_replaces_issue_id_foreign');
        });
        Schema::table('pay_stub_issues', function (Blueprint $table) {
            $table->dropForeign('pay_stub_issues_issued_by_user_id_foreign');
        });
        Schema::table('pay_stub_issues', function (Blueprint $table) {
            $table->dropForeign('pay_stub_issues_payroll_document_id_foreign');
        });
        Schema::table('pay_stub_issues', function (Blueprint $table) {
            $table->dropForeign('pay_stub_issues_payroll_item_id_foreign');
        });
        Schema::table('payroll_report_validation_issues', function (Blueprint $table) {
            $table->dropForeign('payroll_report_validation_issues_export_row_id_foreign');
        });
        Schema::table('payroll_report_validation_issues', function (Blueprint $table) {
            $table->dropForeign('payroll_report_validation_issues_export_id_foreign');
        });
        Schema::table('payroll_report_export_totals', function (Blueprint $table) {
            $table->dropForeign('payroll_report_export_totals_export_id_foreign');
        });
        Schema::table('payroll_report_export_rows', function (Blueprint $table) {
            $table->dropForeign('payroll_report_export_rows_payroll_item_id_foreign');
        });
        Schema::table('payroll_report_export_rows', function (Blueprint $table) {
            $table->dropForeign('payroll_report_export_rows_export_id_foreign');
        });
        Schema::table('payroll_report_exports', function (Blueprint $table) {
            $table->dropForeign('payroll_report_exports_requested_by_user_id_foreign');
        });
        Schema::table('payroll_report_exports', function (Blueprint $table) {
            $table->dropForeign('payroll_report_exports_template_version_id_foreign');
        });
        Schema::table('payroll_report_exports', function (Blueprint $table) {
            $table->dropForeign('payroll_report_exports_report_definition_id_foreign');
        });
        Schema::table('payroll_report_exports', function (Blueprint $table) {
            $table->dropForeign('payroll_report_exports_payroll_run_id_foreign');
        });
        Schema::table('report_template_fields', function (Blueprint $table) {
            $table->dropForeign('report_template_fields_template_version_id_foreign');
        });
        Schema::table('report_template_versions', function (Blueprint $table) {
            $table->dropForeign('report_template_versions_approved_by_user_id_foreign');
        });
        Schema::table('report_template_versions', function (Blueprint $table) {
            $table->dropForeign('report_template_versions_report_definition_id_foreign');
        });
        Schema::table('report_definitions', function (Blueprint $table) {
            $table->dropForeign('report_definitions_institution_id_foreign');
        });
        Schema::table('rciva_monthly_results', function (Blueprint $table) {
            $table->dropForeign('rciva_monthly_results_f110_submission_id_foreign');
        });
        Schema::table('rciva_monthly_results', function (Blueprint $table) {
            $table->dropForeign('rciva_monthly_results_legal_rate_version_id_foreign');
        });
        Schema::table('rciva_monthly_results', function (Blueprint $table) {
            $table->dropForeign('rciva_monthly_results_payroll_item_id_foreign');
        });
        Schema::table('f110_submissions', function (Blueprint $table) {
            $table->dropForeign('f110_submissions_supporting_document_id_foreign');
        });
        Schema::table('f110_submissions', function (Blueprint $table) {
            $table->dropForeign('f110_submissions_reviewed_by_user_id_foreign');
        });
        Schema::table('f110_submissions', function (Blueprint $table) {
            $table->dropForeign('f110_submissions_period_id_foreign');
        });
        Schema::table('f110_submissions', function (Blueprint $table) {
            $table->dropForeign('f110_submissions_employee_id_foreign');
        });
        Schema::table('payroll_contributions', function (Blueprint $table) {
            $table->dropForeign('payroll_contributions_payroll_item_line_id_foreign');
        });
        Schema::table('payroll_contributions', function (Blueprint $table) {
            $table->dropForeign('payroll_contributions_rate_version_id_foreign');
        });
        Schema::table('payroll_contributions', function (Blueprint $table) {
            $table->dropForeign('payroll_contributions_obligation_type_id_foreign');
        });
        Schema::table('payroll_contributions', function (Blueprint $table) {
            $table->dropForeign('payroll_contributions_payroll_item_id_foreign');
        });
        Schema::table('legal_rate_versions', function (Blueprint $table) {
            $table->dropForeign('legal_rate_versions_approved_by_user_id_foreign');
        });
        Schema::table('legal_rate_versions', function (Blueprint $table) {
            $table->dropForeign('legal_rate_versions_obligation_type_id_foreign');
        });
        Schema::table('legal_obligation_types', function (Blueprint $table) {
            $table->dropForeign('legal_obligation_types_payroll_concept_id_foreign');
        });
        Schema::table('legal_obligation_types', function (Blueprint $table) {
            $table->dropForeign('legal_obligation_types_institution_id_foreign');
        });
        Schema::table('payroll_documents', function (Blueprint $table) {
            $table->dropForeign('payroll_documents_payroll_item_id_foreign');
        });
        Schema::table('payroll_item_attendance', function (Blueprint $table) {
            $table->dropForeign('payroll_item_attendance_attendance_day_id_foreign');
        });
        Schema::table('payroll_item_attendance', function (Blueprint $table) {
            $table->dropForeign('payroll_item_attendance_payroll_item_id_foreign');
        });
        Schema::table('payroll_item_lines', function (Blueprint $table) {
            $table->dropForeign('payroll_item_lines_concept_rule_id_foreign');
        });
        Schema::table('payroll_item_lines', function (Blueprint $table) {
            $table->dropForeign('payroll_item_lines_concept_id_foreign');
        });
        Schema::table('payroll_item_lines', function (Blueprint $table) {
            $table->dropForeign('payroll_item_lines_payroll_item_id_foreign');
        });
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->dropForeign('payroll_items_employee_id_foreign');
        });
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->dropForeign('payroll_items_run_id_foreign');
        });
        Schema::table('payroll_adjustments', function (Blueprint $table) {
            $table->dropForeign('payroll_adjustments_approved_by_user_id_foreign');
        });
        Schema::table('payroll_adjustments', function (Blueprint $table) {
            $table->dropForeign('payroll_adjustments_created_by_user_id_foreign');
        });
        Schema::table('payroll_adjustments', function (Blueprint $table) {
            $table->dropForeign('payroll_adjustments_concept_id_foreign');
        });
        Schema::table('payroll_adjustments', function (Blueprint $table) {
            $table->dropForeign('payroll_adjustments_employee_id_foreign');
        });
        Schema::table('payroll_adjustments', function (Blueprint $table) {
            $table->dropForeign('payroll_adjustments_period_id_foreign');
        });
        Schema::table('employee_recurring_concepts', function (Blueprint $table) {
            $table->dropForeign('employee_recurring_concepts_concept_id_foreign');
        });
        Schema::table('employee_recurring_concepts', function (Blueprint $table) {
            $table->dropForeign('employee_recurring_concepts_employee_id_foreign');
        });
        Schema::table('payroll_concept_rules', function (Blueprint $table) {
            $table->dropForeign('payroll_concept_rules_concept_id_foreign');
        });
        Schema::table('payroll_concepts', function (Blueprint $table) {
            $table->dropForeign('payroll_concepts_company_id_foreign');
        });
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropForeign('payroll_runs_approved_by_user_id_foreign');
        });
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropForeign('payroll_runs_generated_by_user_id_foreign');
        });
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropForeign('payroll_runs_period_id_foreign');
        });
        Schema::table('payroll_periods', function (Blueprint $table) {
            $table->dropForeign('payroll_periods_closed_by_user_id_foreign');
        });
        Schema::table('payroll_periods', function (Blueprint $table) {
            $table->dropForeign('payroll_periods_company_id_foreign');
        });
        Schema::table('attendance_reviews', function (Blueprint $table) {
            $table->dropForeign('attendance_reviews_reviewer_user_id_foreign');
        });
        Schema::table('attendance_reviews', function (Blueprint $table) {
            $table->dropForeign('attendance_reviews_incident_id_foreign');
        });
        Schema::table('attendance_incidents', function (Blueprint $table) {
            $table->dropForeign('attendance_incidents_attendance_day_id_foreign');
        });
        Schema::table('attendance_days', function (Blueprint $table) {
            $table->dropForeign('attendance_days_schedule_assignment_id_foreign');
        });
        Schema::table('attendance_days', function (Blueprint $table) {
            $table->dropForeign('attendance_days_employee_id_foreign');
        });
        Schema::table('attendance_events', function (Blueprint $table) {
            $table->dropForeign('attendance_events_employee_id_foreign');
        });
        Schema::table('attendance_events', function (Blueprint $table) {
            $table->dropForeign('attendance_events_device_id_foreign');
        });
        Schema::table('attendance_events', function (Blueprint $table) {
            $table->dropForeign('attendance_events_import_row_id_foreign');
        });
        Schema::table('employee_biometric_ids', function (Blueprint $table) {
            $table->dropForeign('employee_biometric_ids_device_id_foreign');
        });
        Schema::table('employee_biometric_ids', function (Blueprint $table) {
            $table->dropForeign('employee_biometric_ids_employee_id_foreign');
        });
        Schema::table('biometric_devices', function (Blueprint $table) {
            $table->dropForeign('biometric_devices_branch_id_foreign');
        });
        Schema::table('import_rows', function (Blueprint $table) {
            $table->dropForeign('import_rows_batch_id_foreign');
        });
        Schema::table('import_batches', function (Blueprint $table) {
            $table->dropForeign('import_batches_actor_user_id_foreign');
        });
        Schema::table('import_batches', function (Blueprint $table) {
            $table->dropForeign('import_batches_company_id_foreign');
        });
        Schema::table('vacation_ledger', function (Blueprint $table) {
            $table->dropForeign('vacation_ledger_actor_user_id_foreign');
        });
        Schema::table('vacation_ledger', function (Blueprint $table) {
            $table->dropForeign('vacation_ledger_reversed_entry_id_foreign');
        });
        Schema::table('vacation_ledger', function (Blueprint $table) {
            $table->dropForeign('vacation_ledger_import_row_id_foreign');
        });
        Schema::table('vacation_ledger', function (Blueprint $table) {
            $table->dropForeign('vacation_ledger_request_day_id_foreign');
        });
        Schema::table('vacation_ledger', function (Blueprint $table) {
            $table->dropForeign('vacation_ledger_request_id_foreign');
        });
        Schema::table('vacation_ledger', function (Blueprint $table) {
            $table->dropForeign('vacation_ledger_grant_id_foreign');
        });
        Schema::table('vacation_ledger', function (Blueprint $table) {
            $table->dropForeign('vacation_ledger_employee_id_foreign');
        });
        Schema::table('vacation_grants', function (Blueprint $table) {
            $table->dropForeign('vacation_grants_policy_tier_id_foreign');
        });
        Schema::table('vacation_grants', function (Blueprint $table) {
            $table->dropForeign('vacation_grants_policy_id_foreign');
        });
        Schema::table('vacation_grants', function (Blueprint $table) {
            $table->dropForeign('vacation_grants_employee_id_foreign');
        });
        Schema::table('leave_approval_actions', function (Blueprint $table) {
            $table->dropForeign('leave_approval_actions_actor_user_id_foreign');
        });
        Schema::table('leave_approval_actions', function (Blueprint $table) {
            $table->dropForeign('leave_approval_actions_request_id_foreign');
        });
        Schema::table('leave_request_days', function (Blueprint $table) {
            $table->dropForeign('leave_request_days_schedule_assignment_id_foreign');
        });
        Schema::table('leave_request_days', function (Blueprint $table) {
            $table->dropForeign('leave_request_days_request_id_foreign');
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropForeign('leave_requests_submitted_by_user_id_foreign');
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropForeign('leave_requests_approver_employee_id_foreign');
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropForeign('leave_requests_reason_id_foreign');
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropForeign('leave_requests_request_type_id_foreign');
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropForeign('leave_requests_employee_id_foreign');
        });
        Schema::table('leave_reasons', function (Blueprint $table) {
            $table->dropForeign('leave_reasons_request_type_id_foreign');
        });
        Schema::table('leave_request_types', function (Blueprint $table) {
            $table->dropForeign('leave_request_types_company_id_foreign');
        });
        Schema::table('employee_leave_policies', function (Blueprint $table) {
            $table->dropForeign('employee_leave_policies_policy_id_foreign');
        });
        Schema::table('employee_leave_policies', function (Blueprint $table) {
            $table->dropForeign('employee_leave_policies_employee_id_foreign');
        });
        Schema::table('vacation_entitlement_tiers', function (Blueprint $table) {
            $table->dropForeign('vacation_entitlement_tiers_policy_id_foreign');
        });
        Schema::table('leave_policies', function (Blueprint $table) {
            $table->dropForeign('leave_policies_company_id_foreign');
        });
        Schema::table('non_working_days', function (Blueprint $table) {
            $table->dropForeign('non_working_days_branch_id_foreign');
        });
        Schema::table('non_working_days', function (Blueprint $table) {
            $table->dropForeign('non_working_days_company_id_foreign');
        });
        Schema::table('employee_schedule_assignments', function (Blueprint $table) {
            $table->dropForeign('employee_schedule_assignments_schedule_id_foreign');
        });
        Schema::table('employee_schedule_assignments', function (Blueprint $table) {
            $table->dropForeign('employee_schedule_assignments_employee_id_foreign');
        });
        Schema::table('work_schedule_days', function (Blueprint $table) {
            $table->dropForeign('work_schedule_days_schedule_id_foreign');
        });
        Schema::table('work_schedules', function (Blueprint $table) {
            $table->dropForeign('work_schedules_company_id_foreign');
        });
        Schema::table('employee_novelties', function (Blueprint $table) {
            $table->dropForeign('employee_novelties_official_catalog_value_id_foreign');
        });
        Schema::table('employee_novelties', function (Blueprint $table) {
            $table->dropForeign('employee_novelties_institution_id_foreign');
        });
        Schema::table('employee_novelties', function (Blueprint $table) {
            $table->dropForeign('employee_novelties_employee_id_foreign');
        });
        Schema::table('employee_insurance_periods', function (Blueprint $table) {
            $table->dropForeign('employee_insurance_periods_institution_id_foreign');
        });
        Schema::table('employee_insurance_periods', function (Blueprint $table) {
            $table->dropForeign('employee_insurance_periods_employee_id_foreign');
        });
        Schema::table('institution_catalog_values', function (Blueprint $table) {
            $table->dropForeign('institution_catalog_values_institution_id_foreign');
        });
        Schema::table('employee_affiliations', function (Blueprint $table) {
            $table->dropForeign('employee_affiliations_institution_id_foreign');
        });
        Schema::table('employee_affiliations', function (Blueprint $table) {
            $table->dropForeign('employee_affiliations_employee_id_foreign');
        });
        Schema::table('company_institution_registrations', function (Blueprint $table) {
            $table->dropForeign('company_institution_registrations_institution_id_foreign');
        });
        Schema::table('company_institution_registrations', function (Blueprint $table) {
            $table->dropForeign('company_institution_registrations_branch_id_foreign');
        });
        Schema::table('company_institution_registrations', function (Blueprint $table) {
            $table->dropForeign('company_institution_registrations_company_id_foreign');
        });
        Schema::table('employee_bank_accounts', function (Blueprint $table) {
            $table->dropForeign('employee_bank_accounts_employee_id_foreign');
        });
        Schema::table('salary_history', function (Blueprint $table) {
            $table->dropForeign('salary_history_approved_by_user_id_foreign');
        });
        Schema::table('salary_history', function (Blueprint $table) {
            $table->dropForeign('salary_history_contract_id_foreign');
        });
        Schema::table('salary_history', function (Blueprint $table) {
            $table->dropForeign('salary_history_employee_id_foreign');
        });
        Schema::table('employee_assignments', function (Blueprint $table) {
            $table->dropForeign('employee_assignments_supervisor_employee_id_foreign');
        });
        Schema::table('employee_assignments', function (Blueprint $table) {
            $table->dropForeign('employee_assignments_position_id_foreign');
        });
        Schema::table('employee_assignments', function (Blueprint $table) {
            $table->dropForeign('employee_assignments_area_id_foreign');
        });
        Schema::table('employee_assignments', function (Blueprint $table) {
            $table->dropForeign('employee_assignments_department_id_foreign');
        });
        Schema::table('employee_assignments', function (Blueprint $table) {
            $table->dropForeign('employee_assignments_branch_id_foreign');
        });
        Schema::table('employee_assignments', function (Blueprint $table) {
            $table->dropForeign('employee_assignments_employee_id_foreign');
        });
        Schema::table('employment_contracts', function (Blueprint $table) {
            $table->dropForeign('employment_contracts_employee_id_foreign');
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->dropForeign('employees_user_id_foreign');
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->dropForeign('employees_company_id_foreign');
        });
        Schema::table('positions', function (Blueprint $table) {
            $table->dropForeign('positions_company_id_foreign');
        });
        Schema::table('areas', function (Blueprint $table) {
            $table->dropForeign('areas_department_id_foreign');
        });
        Schema::table('departments', function (Blueprint $table) {
            $table->dropForeign('departments_company_id_foreign');
        });
        Schema::table('branches', function (Blueprint $table) {
            $table->dropForeign('branches_company_id_foreign');
        });
    }
};
