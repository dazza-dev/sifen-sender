<?php

namespace DazzaDev\SifenSender\Responses;

use DazzaDev\SifenSender\Support\Xml;
use DOMElement;

/**
 * Processing result of one document or event (rProtDe, gResProcLote, gResProcEVe).
 */
class ProcessingResult
{
    public const APPROVED = 'Aprobado';

    public const APPROVED_WITH_OBSERVATIONS = 'Aprobado con observación';

    public const REJECTED = 'Rechazado';

    /**
     * @param  array<int, array{code: ?string, message: ?string}>  $messages
     */
    public function __construct(
        public readonly ?string $id,
        public readonly ?string $status,
        public readonly ?string $authorizationNumber,
        public readonly array $messages,
    ) {}

    /**
     * Build the result from a SIFEN result element
     */
    public static function fromElement(DOMElement $element): self
    {
        $messages = [];
        foreach (Xml::all($element, 'gResProc') as $result) {
            $messages[] = [
                'code' => Xml::value($result, 'dCodRes'),
                'message' => Xml::value($result, 'dMsgRes'),
            ];
        }

        return new self(
            Xml::value($element, 'Id') ?? Xml::value($element, 'id'),
            Xml::value($element, 'dEstRes'),
            Xml::value($element, 'dProtAut'),
            $messages,
        );
    }

    /**
     * Whether SIFEN approved the document, with or without observations
     */
    public function isApproved(): bool
    {
        return $this->status !== null && str_starts_with($this->status, self::APPROVED);
    }

    /**
     * Whether SIFEN approved the document with observations
     */
    public function isApprovedWithObservations(): bool
    {
        return $this->status === self::APPROVED_WITH_OBSERVATIONS;
    }

    /**
     * Whether SIFEN rejected the document
     */
    public function isRejected(): bool
    {
        return $this->status === self::REJECTED;
    }

    /**
     * @return array{id: ?string, status: ?string, authorization_number: ?string, messages: array<int, array{code: ?string, message: ?string}>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'authorization_number' => $this->authorizationNumber,
            'messages' => $this->messages,
        ];
    }
}
