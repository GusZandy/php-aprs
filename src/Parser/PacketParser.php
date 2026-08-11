<?php

declare(strict_types=1);

namespace Aprs\Parser;

use Aprs\Exception\InvalidCallsignException;
use Aprs\Exception\ParseException;
use Aprs\Packet\DataType;
use Aprs\Packet\Packet;
use Aprs\Packet\UnknownPacket;
use Aprs\Value\Callsign;
use Aprs\Value\Path;

/**
 * The library's main entry point: turns a raw TNC2 line into a typed packet.
 *
 * ```php
 * $packet = (new PacketParser())->parse('YC2UTC-9>APRS,WIDE1-1:!0748.00S/11022.00E>Hi');
 * ```
 *
 * The TNC2 envelope is decoded first. If the payload is malformed a
 * {@see ParseException} is thrown with the raw line attached; if the payload
 * is merely of a type this version does not decode, an {@see UnknownPacket}
 * is returned instead. Either way nothing is silently dropped.
 */
final class PacketParser
{
    /** @var list<PayloadParser> */
    private array $payloadParsers;

    /**
     * @param list<PayloadParser>|null $payloadParsers defaults to the built-in set
     */
    public function __construct(?array $payloadParsers = null)
    {
        $this->payloadParsers = $payloadParsers ?? [
            new PositionParser(),
            new MessageParser(),
            new MicEParser(),
            new StatusParser(),
            new WeatherParser(),
            new ObjectParser(),
            new TelemetryParser(),
            new ThirdPartyParser(),
        ];

        foreach ($this->payloadParsers as $parser) {
            if ($parser instanceof ParserAware) {
                $parser->setPacketParser($this);
            }
        }
    }

    /**
     * Register an additional payload parser. Parsers added later take
     * precedence over the built-in ones.
     */
    public function register(PayloadParser $parser): self
    {
        if ($parser instanceof ParserAware) {
            $parser->setPacketParser($this);
        }

        array_unshift($this->payloadParsers, $parser);

        return $this;
    }

    /**
     * @throws ParseException if the line is not a well-formed TNC2 packet
     */
    public function parse(string $line): Packet
    {
        $raw = rtrim($line, "\r\n");

        if ($raw === '') {
            throw ParseException::malformed($line, 'Packet is empty');
        }

        if ($raw[0] === '#') {
            throw ParseException::malformed($raw, 'Line is an APRS-IS server comment, not a packet');
        }

        $separator = strpos($raw, ':');

        if ($separator === false) {
            throw ParseException::malformed($raw, 'Packet has no ":" separating header from payload');
        }

        $header = substr($raw, 0, $separator);
        $payload = substr($raw, $separator + 1);

        if ($payload === '') {
            throw ParseException::malformed($raw, 'Packet has an empty information field');
        }

        [$source, $destination, $path] = $this->parseHeader($header, $raw);

        $type = DataType::fromPayload($payload);

        if ($type !== null) {
            foreach ($this->payloadParsers as $parser) {
                if ($parser->supports($type)) {
                    return $parser->parse($type, $source, $destination, $path, $payload, $raw);
                }
            }
        }

        return new UnknownPacket($source, $destination, $path, $payload, $raw);
    }

    /**
     * Like {@see parse()} but returns null instead of throwing — convenient in
     * a receive loop where malformed packets are simply counted.
     */
    public function tryParse(string $line): ?Packet
    {
        try {
            return $this->parse($line);
        } catch (ParseException) {
            return null;
        }
    }

    /**
     * Decode `SOURCE>DESTINATION[,path]`.
     *
     * @return array{0: Callsign, 1: Callsign, 2: Path}
     */
    private function parseHeader(string $header, string $raw): array
    {
        $arrow = strpos($header, '>');

        if ($arrow === false) {
            throw ParseException::malformed($raw, 'Packet header has no ">" separating source from destination');
        }

        $sourceText = substr($header, 0, $arrow);
        $rest = substr($header, $arrow + 1);

        if ($rest === '') {
            throw ParseException::malformed($raw, 'Packet header has no destination');
        }

        $parts = explode(',', $rest);
        $destinationText = array_shift($parts);

        try {
            $source = Callsign::fromString($sourceText);
            $destination = Callsign::fromString($destinationText);
        } catch (InvalidCallsignException $e) {
            throw new ParseException($raw, $e->getMessage(), $e);
        }

        try {
            $path = Path::fromString(implode(',', $parts));
        } catch (ParseException $e) {
            throw new ParseException($raw, $e->reason, $e);
        }

        return [$source, $destination, $path];
    }
}
