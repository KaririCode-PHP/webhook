# ADR-004 — Sending Without Reaching Inward

**Status:** Accepted
**Date:** 2026-12-16

## Context

The URL of an endpoint comes from a customer. Sent to without care, it
makes the sender a proxy into its own network: a URL may name
`169.254.169.254` (the metadata service of a cloud, with its credentials),
`127.0.0.1:6379`, an internal panel, or a name that resolves to one of
them; a redirect from a public endpoint may point there; and a name may
resolve to a public address when it is checked and to a private one a
moment later, when the connection opens (DNS rebinding). Standard Webhooks
lists server-side request forgery among its concerns and advises an
egress proxy that filters internal addresses. The OWASP SSRF Prevention
Cheat Sheet adds that a second lookup between the check and the
connection defeats the check, and asks the client to connect to the
validated address while keeping the host name for the Host header and
TLS. The specification also recommends a timeout of 15 to 30 seconds, and
counts a redirect as a failure.

## Decision

- **The URL.** `EndpointUrl::parse()` accepts only `https://`, a host, an
  optional port, a path and a query: no credentials, no fragment, no
  whitespace or characters outside ASCII, valid percent-encoding, at most
  2048 bytes. The host is a DNS name, a dotted-quad IPv4 address or a
  bracketed IPv6 address; a name whose last label is a number or `0x…`,
  such as `127.1` or `2130706433`, is refused, as the WHATWG URL Standard
  would read it as an IPv4 address.
- **The addresses.** `StreamSender` resolves the host once per attempt
  through a `Resolver` (an IP literal is used as it is), and every address
  must pass the `AddressPolicy`: one refused address refuses the attempt
  (WH_4160), so an answer that mixes a public and a private address gets
  nowhere.
- **The policy.** An address is permitted when it lies in a range the
  application allows, or when PHP's `FILTER_FLAG_GLOBAL_RANGE` accepts it
  (the ranges RFC 6890 marks not global) and it is not in a range that
  filter lets through but that is not public: multicast (224.0.0.0/4), the
  retired 6to4 relay anycast (192.88.99.0/24), documentation (3fff::/20)
  and all IPv6 outside 2000::/3, the block that global unicast addresses
  come from. That last rule replaced a list of IPv6 ranges, which missed
  the IPv4-translated (::ffff:0:0:0/96) and the unallocated addresses. An
  address in 64:ff9b::/96 is judged by the IPv4 address it embeds. IPv4-mapped and IPv4-compatible IPv6
  addresses are not global, so they are refused.
- **The connection.** The socket opens to the checked address; TLS 1.2 or
  1.3 verifies the chain and the certificate's name against the host of
  the URL (`peer_name`), with SNI for names and without it for IP
  literals (RFC 6066). The system's trust store applies, or the CA file
  given, as a private authority needs. When an address refuses the
  connection, the next one is tried.
- **The exchange.** One HTTP/1.1 POST per connection, with Host,
  Content-Length and `Connection: close` written by the sender; the
  answer is read up to the end of the final head, skipping 1xx interim
  heads, at most 16 KiB in all; the body is never read. A redirect is an
  answer like any other (ADR-005): it is never followed.
- **The deadline.** One deadline on the monotonic clock bounds connecting,
  the TLS handshake (done without blocking, so it shares the deadline),
  writing and reading: 15 seconds by default, at most 30 (WH_4165).
- **The seam.** `Sender` is an interface. An application that routes
  webhooks through an egress proxy, as the specification advises for
  defence in depth, implements it; `Resolver` lets it bound or replace DNS.

## Consequences

- A customer cannot make the sender reach loopback, private, link-local,
  metadata or multicast addresses, by a literal, a name, a rebinding name
  or a redirect; the tests cover each way in.
- Webhooks inside a private network need their range named:
  `new AddressPolicy('10.20.0.0/16')`.
- DNS lookups through `SystemResolver` run outside the deadline, with the
  system's resolver timeouts.
- No HTTP keep-alive, HTTP/2, compression or proxy: each attempt opens a
  connection, which is what a webhook sender with a few attempts per
  message needs.

## Alternatives Considered

- **A PSR-18 client.** Rejected for the default sender: a client resolves
  the name itself when it connects, after the check, which is the gap DNS
  rebinding uses, and most follow redirects. An application may still
  wrap one in a `Sender` of its own, behind an egress proxy.
- **A deny list of private ranges written by hand.** Rejected: RFC 6890
  and its successors list more ranges than any short list; PHP's filter
  carries the registry, and the policy adds only what the filter misses.
- **Checking the name, not the addresses.** Rejected: names are what an
  attacker controls.
- **Following redirects after checking each target.** Rejected: the
  specification counts a redirect as a failure and asks the endpoint's
  owner to update the URL.

## References

- OWASP Server-Side Request Forgery Prevention Cheat Sheet:
  https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html
- Standard Webhooks specification, "Server side request forgery (SSRF)",
  "Request timeouts" and "Delivery success and failure":
  https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
- RFC 6890 and the IANA IPv4 and IPv6 Special-Purpose Address Registries.
- RFC 3587 (2000::/3), RFC 6052 (64:ff9b::/96), RFC 2765
  (IPv4-translated), RFC 7526 (6to4 relay), RFC 9637 (3fff::/20).
- RFC 6066 §3 (Server Name Indication); RFC 9110; RFC 9112.
- WHATWG URL Standard, "ends in a number checker".
- OWASP ASVS 5.0 V1.3.6, V12.1.1, V12.3.1, V12.3.2, V12.3.4.

## Amendment — 3.1.0 (2026-12-28)

3.0.1 had a list of IPv6 ranges that are not public, and permitted what the
list missed. Since 3.1.0 the policy refuses all IPv6 outside 2000::/3,
except NAT64 of a public IPv4 address, with `AddressRejectedException`
(WH_4160), as *Decision* says.

KaririCode Specification 4.11.0 §32.3 does not allow a minor version to
narrow what it accepts, and makes no exception for security. It is
therefore an exception of this package, and the README names it under
*Compatibility*. It does not wait for 4.0, because until then a webhook
could go to an address that is not public. A range that the application
gives to `AddressPolicy` is permitted, as before.
