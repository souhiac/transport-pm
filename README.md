# Transport

Raw TCP transport for PocketMine-MP 5 and WaterdogPE. This plugin replaces the RakNet path between the server and WaterdogPE with a persistent TCP connection while preserving Bedrock batches in their original compressed form.

> The protocol is intentionally shared with [`transport-wd`](https://github.com/Iridia-Bedrock/transport-wd). Both projects must use the same secret key.

## How it works

```mermaid
flowchart LR
    C[Bedrock Client] --> W[WaterdogPE<br/>transport-wd]
    W <-->|TCP + Transport packets| S[PocketMine-MP<br/>Transport]
    S --> B[PMMP NetworkSession]
    S --> N[Native Bedrock packets]
```

```mermaid
sequenceDiagram
    participant W as WaterdogPE
    participant T as Transport PMMP
    participant P as NetworkSession
    W->>T: HandshakePacket(v2, nonce, HMAC proof)
    T-->>W: HandshakeResponsePacket(v2, nonce, HMAC proof)
    Note over W,T: Both derive directional ChaCha20-Poly1305 keys
    W->>T: Encrypted LoginPacket(ip, port)
    T->>P: Create/associate the session
    W->>T: ForwardPacket(compressed batch)
    T->>P: Decompress + handleDataPacket()
    P->>T: Outgoing Bedrock batch
    T->>W: ForwardPacket(compressed batch)
    T->>W: Encrypted LatencyPacket request/response
```

The PMMP server registers a network transport named `transport`. A TCP thread accepts connections, validates the handshake, associates the real player IP with the PMMP session, and forwards Bedrock batches in both directions.

### Detailed network view

```mermaid
flowchart TB
    subgraph Bedrock[Bedrock Client]
        Client[Player client]
    end

    subgraph WD[WaterdogPE]
        Rak[Bedrock/RakNet connection]
        CodecWD[Bedrock codec + compression]
        FrameWD[Transport TCP codec]
    end

    subgraph TCP[Persistent TCP connection]
        Header[4-byte frame length]
        Packet[VarInt packet ID + payload]
        Secure[Encrypted payload: magic + direction + sequence + AEAD]
    end

    subgraph PM[PocketMine-MP Server]
        FramePM[TransportEventLoop<br/>TCP thread]
        IPC[Thread → main-thread channel]
        Network[NetworkInterface]
        Session[PMMP NetworkSession]
    end

    Client <--> Rak
    Rak <--> CodecWD
    CodecWD <--> FrameWD
    FrameWD <--> Header
    Header <--> Packet
    Packet <--> Secure
    Secure <--> FramePM
    FramePM <--> IPC
    IPC <--> Network
    Network <--> Session
```

### Frame structure

```mermaid
flowchart LR
    Length[4 bytes<br/>Frame length] --> Id[VarInt<br/>Packet ID] --> Payload[Transport packet payload]
```

The frame length is validated before any allocation and is capped at 2 MiB on both implementations. After the TCP header, the Transport packet is decoded and dispatched according to its direction (`ServerBoundPacket` or `TransportBoundPacket`).

### Connection lifecycle

```mermaid
stateDiagram-v2
    [*] --> TCPConnect
    TCPConnect --> AwaitHandshake
    AwaitHandshake --> AwaitLogin: Valid v2 proof + response
    AwaitHandshake --> Closed: Invalid key / timeout
    AwaitLogin --> Connected: Encrypted LoginPacket received
    AwaitLogin --> Closed: Timeout / disconnect
    Connected --> Connected: ForwardPacket
    Connected --> Connected: LatencyPacket request → response
    Connected --> Closed: DisconnectPacket
    Closed --> [*]
```

## Code structure

```text
src/souhi/Transport/
├── Transport.php              # PMMP plugin and transport activation
├── NetworkTransport.php       # PMMP NetworkInterface adapter
├── NetworkInterface.php       # sessions, I/O and server-side processing
├── TransportServer.php        # TCP thread and network framing
├── TransportThread.php        # native thread startup
├── TransportPacketSender.php  # writes to the network thread
├── packet/                    # wire protocol shared with transport-wd
│   ├── *Packet.php
│   ├── TransportPacket.php
│   ├── PacketPool.php
│   └── ProtocolInfo.php
├── security/                  # handshake, key derivation, ciphers and sessions
│   ├── TransportHandshake.php
│   ├── SessionKeyDeriver.php
│   ├── TransportCipher.php
│   └── EncryptionContext.php
└── handler/                   # packet dispatch and handling logic
```

## Shared protocol

| ID | Packet | Direction | Payload |
|---:|---|---|---|
| `0x01` | `LoginPacket` | WaterdogPE → PMMP | big-endian IP length, UTF-8 IP, big-endian unsigned short port |
| `0x02` | `DisconnectPacket` | bidirectional | remaining UTF-8 reason |
| `0x03` | `ForwardPacket` | bidirectional | raw Bedrock batch |
| `0x04` | `HandshakePacket` | WaterdogPE → PMMP | version, capabilities, 16-byte client nonce, HMAC-SHA-256 proof |
| `0x05` | `LatencyPacket` | bidirectional + PMMP main-thread bridge | timestamp, client/proxy latency, proxy/PocketMine latency, little-endian |
| `0x08` | `HandshakeResponsePacket` | PMMP → WaterdogPE | version, capabilities, client nonce, 16-byte server nonce, HMAC-SHA-256 proof |

All multi-byte handshake fields are fixed-width bytes; nonce and proof sizes are strict. The shared secret is never sent over TCP.

### Secure session

The handshake authenticates both peers before a login is accepted:

```mermaid
sequenceDiagram
    participant W as WaterdogPE
    participant P as PMMP Transport
    W->>P: HandshakePacket(v2, capabilities, clientNonce, HMAC(secret, client data))
    P->>P: Verify version, capability and proof
    P->>W: HandshakeResponsePacket(v2, negotiated capabilities, both nonces, HMAC(secret, transcript))
    W->>W: Verify response and derive session keys with HKDF-SHA-256
    P->>P: Derive the same session keys
    W->>P: magic + direction + sequence + ChaCha20-Poly1305(LoginPacket)
    P->>W: magic + direction + sequence + ChaCha20-Poly1305(Transport packet)
```

After the response, each direction has a separate key and a monotonically increasing sequence. A replayed, reordered or modified frame is rejected. The AEAD overhead is 26 bytes per Transport frame (including the 16-byte authentication tag); no extra handshake is performed for every packet.

### Compression

`transport-wd` can send `Zstd` (`0xFE`), `Zlib` (`0x00`) or no compression (`0xFF`). Zstd with a negative or low level (`-1`) is generally the fastest option, but it requires the PHP `zstd` extension on PMMP. Without that extension, set `use-zstd: false` in `transport-wd` to use Zlib. The PMMP server rejects oversized frames before allocation or decompression, and caps decompressed batches at 2 MiB and 100 packets. Encryption is applied after Bedrock compression, so already-compressed batches are not recompressed.

Actual performance depends on batch size and CPU. Zstd often reduces CPU/network latency, while Zlib remains the most compatible option. ChaCha20-Poly1305 is designed for low-latency software encryption and adds one AEAD operation per Transport frame.

```mermaid
flowchart LR
    Batch[Bedrock batch] --> Existing{Already compressed?}
    Existing -->|Yes, Zlib or None| Pass[Forward without recompression]
    Existing -->|Yes, supported Zstd| Pass
    Existing -->|No| Capability{Zstd available?}
    Capability -->|Yes| Zstd[Zstd level -1/low]
    Capability -->|No| Zlib[Zlib fallback]
    Zstd --> Frame[Compression header + payload]
    Zlib --> Frame
    Pass --> Frame
```

### Unified latency probe

There is only one latency packet. `upstreamLatency = -1` is a request from PMMP; WaterdogPE replies with the same packet ID and fills the measured upstream latency. This avoids maintaining separate ping/pong packet classes while keeping the wire format fixed and branch-free:

```mermaid
sequenceDiagram
    participant P as PMMP
    participant W as WaterdogPE
    P->>W: LatencyPacket(timestamp, upstream=-1, downstream=-1)
    Note over W: Measure player → WaterdogPE latency
    W->>P: LatencyPacket(timestamp, upstream, downstream=-1)
    P->>P: Complete downstream and forward the same packet to the main thread
    Note over P: Add upstream + downstream and update NetworkSession
```

## Installation

1. Build the PMMP plugin with `composer build`; this creates `build/Transport.phar`.
2. Place `build/Transport.phar` in `plugins/` and start PMMP once.
3. Configure `plugin_data/Transport/config.yml`.
4. Use exactly the same `secret-key` in `transport-wd`.
5. Configure the WaterdogPE server with the TCP server type expected by `transport-wd`.

The PMMP configuration also exposes the operational limits used by the event
loop: `max-frame-bytes`, `max-decompressed-batch-bytes`,
`max-packets-per-batch`, `max-frames-per-cycle`, `max-read-bytes-per-cycle`,
`outbound-queue-bytes`, `ping-interval-ms`, `ping-timeout-ms`,
`listen-backlog`, `max-connections`, TCP buffer sizes, and `tcp-no-delay`.
Packet rate limits remain owned by PocketMine's `NetworkSession`, so Transport does not
apply a second budget before forwarding packets to PMMP.

## Quality and build

The project exposes its build commands directly through Composer:

```bash
composer update
composer build             # create build/Transport.phar
composer csfixer           # fix code style
composer csfixer-check     # check without modifying files
composer analyze           # PHPStan
composer qa                # style + static analysis
```

GitHub CI runs the checks in verification mode on pushes and pull requests.

## Releases

The `Transport.phar` artifact is built and attached automatically when a `v*` tag is pushed.
Changing the plugin version in `plugin.yml` on `main` also creates the matching tag and GitHub
release automatically. Ordinary commits without a version change only run the quality workflows.

## Recommended improvements

- Add TCP integration tests between PMMP and WaterdogPE for every packet and a real session.
- Add key rotation after a large frame/byte budget; the current sequence counters already provide the boundary needed for a future rekey packet.
- Negotiate Zstd/Zlib/none explicitly once both sides expose their runtime capabilities.
- Benchmark ChaCha20-Poly1305 against AES-GCM only if deployment hardware makes it relevant; the current choice avoids a provider-dependent fallback.
- Expose metrics for connections, bytes, latency, decoding errors and authentication failures.
- Add controlled reconnection and clean TCP-thread shutdown during PMMP shutdown.
- Add a live WaterdogPE-to-PocketMine integration test and expose queue/drop/authentication metrics.

## Verification status

The reorganization and static quality checks are prepared locally. No commit or push has been performed.
