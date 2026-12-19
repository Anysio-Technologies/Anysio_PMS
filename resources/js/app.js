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
window.fillDocumentTemplateImages = fillTemplateImages;
import './lease-invoice-documents';
import Alpine from 'alpinejs';
import { receiptPreviewHistoryDirective } from './receipt-preview-history';
Alpine.directive('receipt-preview-history', receiptPreviewHistoryDirective);
import { smartReceipt } from './smart-receipt';
Alpine.data('smartReceipt', smartReceipt);
import { ssmCertificateScan } from './ssm-certificate-scan';
Alpine.data('ssmCertificateScan', ssmCertificateScan);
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
import { invoiceStatement } from './invoice-statement';
import { invoiceTable } from './invoice-table';
import { agreementBreakdown } from './agreement-breakdown';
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
Alpine.data('invoiceTable', invoiceTable);
Alpine.data('utilityReadings', utilityReadings);
Alpine.data('utilityAllocationEditor', utilityAllocationEditor);
Alpine.data('utilityTariffSettings', utilityTariffSettings);
Alpine.data('utilityTariffManager', utilityTariffManager);
Alpine.data('feeTypeSettings', feeTypeSettings);
window.agreementBreakdown = agreementBreakdown;
window.Alpine = Alpine;
Alpine.data('serviceRequestNavigation', serviceRequestNavigation);
import { handbookSearch, handbookPanel, handbookEditor, enableHandbookImageZoom } from './handbook';
Alpine.data('handbookSearch', handbookSearch);
Alpine.data('handbookPanel', handbookPanel);
Alpine.data('handbookEditor', handbookEditor);
enableHandbookImageZoom();
Alpine.start();

import { initAjaxSearch } from './ajax-search';
import { createAgreementEditor, updateBlocks } from './editor/init';

document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.querySelector('#table-search-input');
    if (searchInput) {
        initAjaxSearch('#table-search-input', '#lease-table-wrapper');
    }
});

window.createAgreementEditor = createAgreementEditor;
window.updateBlocks = updateBlocks;
import './customer-service';
import './tenant-lease-navigation';

import './maintenance';
