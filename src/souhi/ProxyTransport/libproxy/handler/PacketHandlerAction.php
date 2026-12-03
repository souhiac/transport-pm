<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\handler;

enum PacketHandlerAction
{
    /**
     * The packet will be decoded and handled normally.
     */
    case HANDLED;
    /**
     * The packet will be discarded without decoding and a debug message logged, usually because it wasn't expected.
     */
    case DISCARD_WITH_DEBUG;
    /**
     * The packet will be discarded silently without decoding, usually because it was explicitly marked with #[SilentDiscard].
     */
    case DISCARD_SILENT;
}
