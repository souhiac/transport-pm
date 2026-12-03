# Transport architecture audit

## Scope and baseline

This audit covers the current `transport-pm` and `transport-wd` working trees,
the bundled PocketMine sources under `vendor/axolotl-pm`, and the Netty
pipeline in the WaterdogPE plugin. Existing uncommitted changes were retained.

PocketMine's `PacketHandler`, `PacketHandlerDefaultImplTrait`,
`PacketHandlerInspector`, `PacketPool`, `NetworkSession`, and encryption
classes establish the useful conventions: packet behavior belongs to handlers,
dispatch is selected by packet type rather than `instanceof` chains, and
decoding is separated from handling. The Transport protocol keeps those
conventions while retaining a proxy-specific TCP frame and handshake.

## Findings before this pass

* `TransportServer` stored socket, input buffer, authentication, handler,
  encryption, and ping state in many parallel arrays, making close paths prone
  to stale state.
* TCP writes were performed with one `socket_write()` call. Partial writes
  could truncate a frame, and a slow peer could block the transport thread.
* The read loop did not have explicit per-connection frame/byte budgets.
* Zlib allowed PocketMine's default 8 MiB decompression limit while Transport
  advertised a 2 MiB limit; Zstandard was decompressed before an output bound
  was supplied.
* WaterdogPE accepted 16 MiB frames while PocketMine accepted 65,535 bytes.
* Packet decoders logged trailing bytes but did not reject them for fixed-size
  packets. Java also leaked the temporary decrypted buffer when decoding threw.
* The WaterdogPE README described removed ping/pong and latency classes and was
  not an accurate English description of the current pipeline.

## Applied architecture

`TransportConnection` now owns the mutable state for one socket: framing
buffers, authentication, encryption context, current handler, ping timestamps,
read budgets, and a bounded outbound queue. `TransportServer` keeps only the
connection map and global handler/rate-limit registries. `TransportEventLoop`
provides the explicit `runOnce()` boundary for the dedicated transport thread.

The PHP event loop now:

* uses non-blocking accepted sockets;
* limits a connection to 16 complete frames and 256 KiB of reads per cycle;
* writes through a queue that handles partial writes and caps queued bytes at
  4 MiB per connection;
* rejects frames larger than 2 MiB before payload allocation;
* validates fixed-size packet trailing bytes;
* bounds zlib and zstd decompression at 2 MiB;
* isolates exceptions and queue saturation to the affected connection.

All of these limits are configurable in `resources/config.yml`; values are
validated and clamped by `TransportConfig` rather than copied directly from
untrusted YAML input. WaterdogPE exposes matching frame-size and TCP_NODELAY
settings in its own `config.yml`.

The Java pipeline now uses the same 2 MiB frame limit (including the 4-byte
length field in Netty's decoder configuration), rejects trailing bytes on
fixed-size packets, and releases temporary decrypted buffers in a `finally`
block. Netty remains responsible for event-loop scheduling and write
backpressure; no player thread is created.

## Deliberately retained

* The single `LatencyPacket` is retained for both directions.
* The handshake response is sent unencrypted; encryption starts only after the
  response and both sides derive directional ChaCha20-Poly1305 keys.
* Bedrock batches remain opaque `ForwardPacket` payloads on the transport wire.
  PocketMine decodes them only after the transport thread applies its bounds.
* PocketMine's handler inspector is retained because it avoids decoding packet
  types a handler cannot process, matching the local PocketMine design.

## Remaining risks and follow-up

* A live WaterdogPE-to-PocketMine integration test is still required; the
  available environment has no PHP runtime and no live proxy/server pair.
* The IPC channel between PocketMine's main thread and the transport thread
  still uses the existing Pthreads channel abstraction. A future revision can
  add a global byte budget and drop metrics to that channel.
* The PHP server's PacketRateLimiter remains the final game-packet budget;
  exposing transport counters (drops, queue saturation, auth failures) would
  improve operations without adding per-packet production logs.

## Verification

`transport-wd`: `./mvnw.cmd -q test` passed after the codec and documentation
changes. PHP/Composer checks could not run because neither `php` nor
`composer` is installed in the current environment.
