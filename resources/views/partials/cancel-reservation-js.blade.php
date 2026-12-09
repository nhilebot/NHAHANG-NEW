{{--
    Popup xác nhận khi bấm Hủy đặt bàn (dùng cho Website khách hàng và trang Quản lý).
    - Hủy sớm (còn >= FREE_CANCEL_MINUTES): hỏi xác nhận, được hoàn 100% cọc.
    - Hủy muộn: hiện cảnh báo mất cọc; đồng ý thì gửi confirm_late=1 lên server.
    Mốc thời gian so theo EPOCH (giây) nên không phụ thuộc múi giờ; có bù lệch đồng hồ giữa máy khách và server.
    Server vẫn kiểm tra lại toàn bộ, JS chỉ để hiển thị cảnh báo.
--}}
@once
<script>
(function () {
    var offset = null; // = giờ server - giờ trình duyệt (giây)

    function serverNow(form) {
        if (offset === null) {
            offset = Number(form.dataset.serverNow) - Math.floor(window.__cancelPageLoadedAt / 1000);
        }
        return Math.floor(Date.now() / 1000) + offset;
    }

    window.__cancelPageLoadedAt = window.__cancelPageLoadedAt || Date.now();

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.classList || !form.classList.contains('js-cancel-reservation')) return;

        var held = form.dataset.depositHeld === '1';
        var late = false;
        var message;

        if (held) {
            var secondsLeft = Number(form.dataset.bookingTs) - serverNow(form);
            late = secondsLeft < Number(form.dataset.freeSeconds);
            message = late ? form.dataset.lateMsg : form.dataset.freeMsg;
        } else {
            message = form.dataset.unpaidMsg;
        }

        if (!window.confirm(message)) {
            e.preventDefault();
            return;
        }

        var flag = form.querySelector('input[name="confirm_late"]');
        if (flag) flag.value = late ? '1' : '0';
    });
})();
</script>
@endonce
