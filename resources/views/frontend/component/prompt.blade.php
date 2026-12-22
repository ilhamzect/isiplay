{{-- <link href="{{ asset('css/install.css') }}?{{ time() }}" rel="stylesheet"> --}}

<div id="prompt" class="modal-card" style="display:none;">
    <div class="card">
        <div class="card-body">
            <div class="row mt-4">
                <div id="loadingMark" class="col-12" style="display:none;">
                    <div class="spinLoadingRow row align-items-center justify-content-center">
                        <div class="col-md-12 d-flex justify-content-center">
                            <div class="spinLoadingItem">
                                <span class="spinnerLoading"></span>
                            </div>
                        </div>    
                    </div>
                </div>
                <div id="successMark" class="col-12" style="display:none;">
                    <div class="success-checkmark">
                        <div class="check-icon">
                            <span class="icon-line line-tip"></span>
                            <span class="icon-line line-long"></span>
                            <div class="icon-circle"></div>
                            <div class="icon-fix"></div>
                        </div>
                    </div>
                </div>
                <div id="errorMark" class="col-12 mb-4" style="display:none;">
                    <div class="errorMark text-center d-flex justify-content-center">
                        <div class="circle-border"></div>
                        <div class="circle">
                            <div class="error"></div>
                        </div>
                    </div>
                </div>
                <div class="col-12 text-center mb-2">
                    <h5 id="promptTitle"></h5>
                    <p id="promptMsg"></p>
                    <a id="closeBtn" onclick="closePrompt();" class="btn my-btn-secondary">Close</a>
                </div>
            </div>
        </div>
    </div>
</div>

@push('footer_script')
<script>
    function openPrompt(type, msg = '', title = '', btn = true) {
        // Hide all marks first
        $('#loadingMark, #successMark, #errorMark').hide();
        
        if (type === 'loading') {
            $('#loadingMark').show();
            title = title || 'Loading...';
            msg = msg || 'Please wait while we process your request.';
        } 
        else if (type === 'success' || type == true) {
            $('#successMark').show();
            title = title || 'Success Message';
            msg = msg || 'Operation completed successfully.';
        } 
        else if (type === 'error' || type == false) {
            $('#errorMark').show();
            title = title || 'Error';
            msg = msg || 'Something went wrong.';
        }

        // Set title & message
        $('#promptTitle').html(title);
        $('#promptMsg').html(msg);

        // Show or hide button
        $('#closeBtn').toggle(btn !== 'hide');

        // Show modal
        $('#prompt').show();
    }

    function closePrompt() {
        $('#prompt').hide();
        $('#promptTitle, #promptMsg').empty();
    }

    // Auto-open loading if URL has ?loading
    $(document).ready(function(){
        const params = new URLSearchParams(window.location.search);
        if (params.has('loading')) {
            openPrompt('loading');
        }
    });
</script>
@endpush
