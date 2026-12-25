import './bootstrap';
import { compressPhoto } from './photo-compression';
import { initializePhotoUploads } from './photo-upload-inputs';
window.compressPhoto = compressPhoto;
initializePhotoUploads();
import { focusFormErrors, focusInvalidForm } from './form-validation';
window.formValidation = { focusFormErrors, focusInvalidForm };
import { enableBulkGridNavigation } from './bulk-grid-navigation';
enableBulkGridNavigation();
import { replaceTemplateVariables, fillTemplateImages } from './template-variable-replacement';
window.replaceDocumentTemplateVariables = replaceTemplateVariables;
window.maintenanceInvoiceRows = maintenanceInvoiceRows;
window.fillDocumentTemplateImages = fillTemplateImages;
import { maintenanceInvoiceRows } from './maintenance-invoice-rows';
import './lease-invoice-documents';
import Alpine from 'alpinejs';
// Date fields call these globals when Alpine starts, so they must be set before Alpine.start().
import flatpickr from 'flatpickr';
import monthSelectPlugin from 'flatpickr/dist/plugins/monthSelect';
window.flatpickr = flatpickr;
window.monthSelectPlugin = monthSelectPlugin;
// The chart library is 1 MB: download it only when someone opens a chart.
window.loadApexCharts = () => import('apexcharts').then(module => module.default);
import { receiptPreviewHistoryDirective } from './receipt-preview-history';
Alpine.directive('receipt-preview-history', receiptPreviewHistoryDirective);
import { smartReceipt } from './smart-receipt';
Alpine.data('smartReceipt', smartReceipt);
// Document previews need only the page layout. The template editor itself (over 400 KB) is loaded by
// ./document-editor/page when it opens; never import ./document-editor/editor here, or every page downloads it.
// Previews call this as soon as Alpine starts, so it must be set before Alpine.start().
import { documentHtml, printDocument, resizeDocumentPaper } from './editor/document-layout';
window.documentLayout = { documentHtml, printDocument, resizeDocumentPaper };
import { documentEditor, clearTemplateDrafts } from './document-editor/page';
Alpine.data('documentEditor', documentEditor);
window.clearTemplateDrafts = clearTemplateDrafts;
import { notificationDropdown } from './notification-dropdown';
Alpine.data('notificationDropdown', notificationDropdown);
import { passkeyLogin, passkeyManager, passkeySetupPrompt } from './passkeys';
Alpine.data('passkeyLogin', passkeyLogin);
Alpine.data('passkeyManager', passkeyManager);
Alpine.data('passkeySetupPrompt', passkeySetupPrompt);
import { pushNotifications } from './push-notifications';
import { notificationPreferences } from './notification-preferences';
Alpine.data('pushNotifications', pushNotifications);
Alpine.data('notificationPreferences', notificationPreferences);
import { advancePaymentNotice } from './advance-payment-notice';
import { serviceRequestNavigation } from './service-request-navigation';
import collapse from '@alpinejs/collapse';
import { invoiceStatement, statementTemplatePicker } from './invoice-statement';
import { reportChart } from './reports/charts';
import { reportForm } from './reports/form';
import { reportPrintOptions, reportView } from './reports/view';
import { invoiceTable } from './invoice-table';
import { agreementBreakdown } from './agreement-breakdown';
import { invoiceFormat } from './invoice-format';
import { utilityReadings, utilityAllocationEditor } from './utility-readings';
import { utilityTariffSettings, utilityTariffManager } from './utility-tariff-settings';
import { feeTypeSettings } from './fee-type-settings';

import { tenantBulkEditor } from './tenant-bulk-editor';
import { ownerBulkEditor } from './owner-bulk-editor';
import { propertyBulkEditor } from './property-bulk-editor';

Alpine.data('tenantBulkEditor', tenantBulkEditor);
Alpine.data('ownerBulkEditor', ownerBulkEditor);
Alpine.data('propertyBulkEditor', propertyBulkEditor);
Alpine.plugin(collapse);
Alpine.data('advancePaymentNotice', advancePaymentNotice);
Alpine.data('invoiceStatement', invoiceStatement);
Alpine.data('statementTemplatePicker', statementTemplatePicker);
Alpine.data('reportChart', reportChart);
Alpine.data('reportForm', reportForm);
Alpine.data('reportPrintOptions', reportPrintOptions);
Alpine.data('reportView', reportView);
Alpine.data('invoiceTable', invoiceTable);
Alpine.data('utilityReadings', utilityReadings);
Alpine.data('utilityAllocationEditor', utilityAllocationEditor);
Alpine.data('utilityTariffSettings', utilityTariffSettings);
Alpine.data('utilityTariffManager', utilityTariffManager);
Alpine.data('feeTypeSettings', feeTypeSettings);
window.agreementBreakdown = agreementBreakdown;
window.invoiceFormat = invoiceFormat;
window.Alpine = Alpine;
Alpine.data('serviceRequestNavigation', serviceRequestNavigation);
import { handbookSearch, handbookPanel, handbookEditor, enableHandbookImageZoom } from './handbook';
Alpine.data('handbookSearch', handbookSearch);
Alpine.data('handbookPanel', handbookPanel);
Alpine.data('handbookEditor', handbookEditor);
enableHandbookImageZoom();
import { reminderStore } from './reminders';
const reminderConfig = document.querySelector('[data-reminders]')?.dataset ?? {};
Alpine.store('reminders', reminderStore({ loginKey: reminderConfig.loginKey, userId: reminderConfig.userId }));
Alpine.start();

import { initAjaxSearch } from './ajax-search';

document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.querySelector('#table-search-input');
    if (searchInput) {
        initAjaxSearch('#table-search-input', '#lease-table-wrapper');
    }
});

import './customer-service';
import './tenant-lease-navigation';

import './maintenance';
