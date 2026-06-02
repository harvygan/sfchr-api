<div class="modal fade" id="sharedPrintPreviewModal" tabindex="-1" aria-labelledby="sharedPrintPreviewTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered print-preview-dialog">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="sharedPrintPreviewTitle">
                        <i class="bi bi-printer me-2"></i>Print Preview
                    </h5>
                    <small class="text-muted">Review the form before printing.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div class="print-preview-stage">
                    <div class="print-preview-loading" id="sharedPrintPreviewLoading">
                        <span class="spinner-border text-primary" role="status" aria-hidden="true"></span>
                        <span>Loading print preview...</span>
                    </div>
                    <iframe id="sharedPrintPreviewFrame" title="Printable form preview"></iframe>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" id="sharedPrintPreviewOpenTab">
                    <i class="bi bi-box-arrow-up-right me-1"></i>Open New Tab
                </button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="sharedPrintPreviewPrint">
                    <i class="bi bi-printer me-1"></i>Print
                </button>
            </div>
        </div>
    </div>
</div>
