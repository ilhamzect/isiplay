<div id="myToast" class="toast align-items-center" role="alert" aria-live="assertive" aria-atomic="true">
    <div class="d-flex bottom-0 end-0">
        <div id="message-toast" class="toast-body"></div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
    </div>
</div>
<script>
    function toaster(type, message) {
        var icon = {
            success: '<i class="fa-regular fa-circle-check"></i> &nbsp;',
            error: '<i class="fa-regular fa-circle-xmark"></i> &nbsp;',
            loading: '<span class="loaderToast"></span> &nbsp;',
        }[type] || '';
        $('#myToast').removeClass('err success loading').addClass(type === 'error' ? 'err' : type);
        $('#message-toast').html(icon).append(document.createTextNode(' ' + message));
        $('#myToast').toast('show');
    }
</script>
