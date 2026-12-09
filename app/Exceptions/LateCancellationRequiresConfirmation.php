<?php

namespace App\Exceptions;

/**
 * Ném ra khi hủy muộn (mất cọc) nhưng người dùng CHƯA xác nhận popup cảnh báo.
 * Là DomainException nên các nơi bắt DomainException vẫn hiển thị được thông báo.
 */
class LateCancellationRequiresConfirmation extends \DomainException
{
}
