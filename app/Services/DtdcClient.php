<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class DtdcClient
{
    public function book(Order $order, bool $isCod): string
    {
        $origin = (array) config('dtdc.origin');
        $destination = [
            'name' => $order->name,
            'phone' => $order->mobile,
            'address_line_1' => $order->address,
            'pincode' => $order->pincode,
            'city' => $order->city,
            'state' => $order->state,
        ];
        $this->validateBooking($order, $origin, $destination, $isCod);

        if (filled(config('dtdc.pincode_token'))) {
            try {
                $serviceability = $this->serviceability($destination['pincode']);
            } catch (DtdcException | ConnectionException) {
                throw new DtdcException('DTDC pincode lookup failed before sending the booking.', DtdcException::BOOKING_REJECTED);
            }
            if (!$serviceability['serviceable']) {
                throw new DtdcException('DTDC pincode lookup reports no delivery service at the destination.', DtdcException::BOOKING_REJECTED);
            }
            if ($isCod && !$serviceability['cod_serviceable']) {
                throw new DtdcException('DTDC pincode lookup reports that COD is unavailable at the destination.', DtdcException::BOOKING_REJECTED);
            }
        }

        $consignment = [
            'customer_code' => config('dtdc.customer_code'),
            'customer_reference_number' => $order->order_number,
            'service_type_id' => config('dtdc.service_type'),
            'commodity_id' => config('dtdc.commodity'),
            'is_risk_surcharge_applicable' => (bool) config('dtdc.risk_surcharge'),
            'load_type' => 'NON-DOCUMENT',
            'consignment_type' => 'Forward',
            'num_pieces' => '1',
            'dimension_unit' => 'CM',
            'length' => $order->box_length,
            'width' => $order->box_breadth,
            'height' => $order->box_height,
            'weight_unit' => 'KG',
            'weight' => number_format((float) $order->total_weight / 1000, 5, '.', ''),
            'declared_value' => $order->total_amount,
            'origin_details' => array_map('strval', $origin),
            'destination_details' => array_map('strval', $destination),
            'invoice_number' => $order->invoice_number,
        ];
        if ($isCod) {
            $consignment['cod_collection_mode'] = 'CASH';
            $consignment['cod_amount'] = $order->remaining_cod_amount;
        }
        $description = $order->items
            ->filter(fn ($item) => filled($item->product_name))
            ->map(fn ($item) => $item->quantity.' x '.trim($item->product_name))
            ->implode(', ');
        if ($description !== '') {
            $consignment['description'] = mb_substr($description, 0, 250);
            // All order items are packed into the single booked parcel.
            $consignment['pieces_detail'] = [array_intersect_key($consignment, array_flip([
                'description', 'declared_value', 'weight', 'height', 'length', 'width',
            ]))];
        }

        $response = $this->px('booking_url', ['consignments' => [$consignment]]);
        $entry = $response->json('data.0');
        if (in_array($response->status(), [400, 401, 403], true)
            || ($response->ok() && data_get($entry, 'success') === false)) {
            $reason = $this->bookingRejectionReason($response, $entry);
            throw new DtdcException($reason, DtdcException::BOOKING_REJECTED);
        }
        $awb = data_get($entry, 'reference_number');
        if (!$response->ok() || data_get($entry, 'success') !== true
            || (string) data_get($entry, 'customer_reference_number') !== (string) $order->order_number
            || !is_scalar($awb) || !preg_match('/^[A-Za-z0-9]{1,64}$/D', (string) $awb)) {
            throw new DtdcException('DTDC did not confirm the booking (HTTP '.$response->status().'). Check the order reference in DTDC before retrying.');
        }

        return (string) $awb;
    }

    private function validateBooking(Order $order, array $origin, array $destination, bool $isCod): void
    {
        foreach (['api_key', 'customer_code', 'service_type', 'commodity'] as $setting) {
            if (blank(config('dtdc.'.$setting))) {
                throw new DtdcException('Missing DTDC setting DTDC_'.strtoupper($setting).'.', DtdcException::BOOKING_REJECTED);
            }
        }

        try {
            $this->url('booking_url');
        } catch (DtdcException) {
            throw new DtdcException('DTDC_BOOKING_URL must contain a valid HTTPS endpoint.', DtdcException::BOOKING_REJECTED);
        }

        $fields = ['name' => 'name', 'phone' => 'phone number', 'address_line_1' => 'address', 'city' => 'city', 'state' => 'state'];
        foreach (['Pickup' => $origin, 'Delivery' => $destination] as $type => $address) {
            foreach ($fields as $key => $label) {
                if (blank($address[$key] ?? null)) {
                    throw new DtdcException($type.' '.$label.' is missing.', DtdcException::BOOKING_REJECTED);
                }
            }
            if (!preg_match('/^\d{6}$/D', (string) ($address['pincode'] ?? ''))) {
                throw new DtdcException($type.' pincode must contain six digits.', DtdcException::BOOKING_REJECTED);
            }
        }

        if (!in_array(strtolower(trim((string) $order->country)), ['india', 'in'], true)) {
            throw new DtdcException('Delivery country must be India for this DTDC service.', DtdcException::BOOKING_REJECTED);
        }

        foreach (['total_weight' => 'weight', 'box_length' => 'length', 'box_breadth' => 'width', 'box_height' => 'height'] as $key => $label) {
            if ((float) $order->{$key} <= 0) {
                throw new DtdcException('Parcel '.$label.' must be greater than zero.', DtdcException::BOOKING_REJECTED);
            }
        }

        if ($isCod && (float) $order->remaining_cod_amount <= 0) {
            throw new DtdcException('The COD amount to collect must be greater than zero.', DtdcException::BOOKING_REJECTED);
        }
    }

    private function bookingRejectionReason(Response $response, mixed $entry): string
    {
        foreach ([
            data_get($entry, 'message'),
            data_get($entry, 'error_message'),
            data_get($entry, 'error.message'),
            data_get($entry, 'error'),
            data_get($entry, 'errors'),
            $response->json('message'),
            $response->json('error.message'),
            $response->json('error'),
            $response->json('errors'),
        ] as $detail) {
            if (is_array($detail)) {
                $detail = implode('; ', array_filter($detail, 'is_string'));
            }
            if (is_string($detail)) {
                $detail = trim(strip_tags($detail));
                if ($detail !== '') {
                    $detail = str_replace((string) config('dtdc.api_key'), '[redacted]', $detail);
                    return 'DTDC rejected the booking: '.mb_substr($detail, 0, 180);
                }
            }
        }

        return match ($response->status()) {
            401 => 'DTDC rejected authentication (HTTP 401). Check the API key and environment.',
            403 => 'DTDC denied booking access (HTTP 403). Check account permissions with DTDC.',
            default => 'DTDC rejected the booking without a reason (HTTP '.$response->status().').',
        };
    }

    public function shippingLabel(string $awb): string
    {
        if (blank(config('dtdc.api_key'))) {
            throw new DtdcException('DTDC account credentials are unavailable.');
        }

        $response = $this->request()->accept('application/pdf')
            ->withHeaders(['api-key' => config('dtdc.api_key')])
            ->get($this->url('label_url'), [
                'reference_number' => $awb,
                'label_code' => 'SHIP_LABEL_4X6',
                'label_format' => 'pdf',
            ]);
        if (!$response->ok() || !str_starts_with($response->body(), '%PDF-')) {
            throw new DtdcException('DTDC shipping label is unavailable.');
        }

        return $response->body();
    }

    public function cancel(string $awb): void
    {
        if (blank(config('dtdc.customer_code'))) {
            throw new DtdcException('DTDC cancellation is unavailable.');
        }
        $response = $this->px('cancel_url', [
            'AWBNo' => [$awb],
            'customerCode' => config('dtdc.customer_code'),
        ]);
        $entries = $response->json('successConsignments');
        if ($response->ok() && $response->json('success') === true && is_array($entries)) {
            foreach ($entries as $entry) {
                if (data_get($entry, 'success') === true
                    && (string) data_get($entry, 'reference_number') === $awb) {
                    return;
                }
            }
        }
        throw new DtdcException('DTDC did not confirm shipment cancellation.');
    }

    public function serviceability(string $pincode): array
    {
        $origin = (string) config('dtdc.origin.pincode');
        $token = (string) config('dtdc.pincode_token');
        if (!preg_match('/^\d{6}$/D', $origin) || $token === '') {
            throw new DtdcException('DTDC pincode lookup is unavailable.');
        }
        $response = $this->request()->withToken($token)->post($this->url('pincode_url'), [
            'orgPincode' => $origin,
            'desPincode' => $pincode,
        ]);
        $details = $response->json('ZIPCODE_RESP.0');
        if (!$response->ok() || !is_array($details)) {
            throw new DtdcException('DTDC could not check this pincode.');
        }
        $serviceable = strtoupper((string) ($details['SERVFLAG'] ?? '')) === 'Y';

        return [
            'pincode' => $pincode,
            'serviceable' => $serviceable,
            'cod_serviceable' => $serviceable && strtoupper((string) ($details['SERV_COD'] ?? '')) === 'Y',
        ];
    }

    public function track(string $awb): ?array
    {
        $configuredToken = (string) config('dtdc.tracking_token');
        $cacheKey = 'dtdc:tracking-token:'.hash('sha256', $this->url('tracking_auth_url').'|'.config('dtdc.tracking_username'));
        $token = $configuredToken ?: Cache::remember($cacheKey, now()->addMinutes(15), fn () => $this->authenticate());
        $response = $this->pullTracking($awb, $token);
        if ($response->status() === 401 && $configuredToken === '') {
            Cache::forget($cacheKey);
            $token = Cache::remember($cacheKey, now()->addMinutes(15), fn () => $this->authenticate());
            $response = $this->pullTracking($awb, $token);
        }

        $header = $response->json('trackHeader');
        $errorDetails = $response->json('errorDetails');
        $trackingError = is_string($errorDetails)
            ? $errorDetails
            : data_get(collect((array) $errorDetails)->firstWhere('name', 'strError'), 'value', '');
        if ($response->successful() && $response->json('statusFlag') === false
            && str_contains(strtoupper((string) $trackingError), 'NO DATA FOUND')) {
            return null;
        }
        if (in_array($response->status(), [401, 403], true)) {
            throw new DtdcException('DTDC rejected tracking access. Check the tracking credentials for the configured DTDC environment.');
        }
        if (!$response->ok() || $response->json('statusFlag') !== true
            || (string) data_get($header, 'strShipmentNo') !== $awb) {
            throw new DtdcException('DTDC tracking is temporarily unavailable.');
        }

        $events = [];
        foreach ((array) $response->json('trackDetails', []) as $event) {
            if (!is_array($event) || empty($event['strAction'])) {
                continue;
            }
            $events[] = [
                'status' => $event['strAction'],
                'date' => $event['strActionDate'] ?? null,
                'time' => $event['strActionTime'] ?? null,
                'location' => $event['strOrigin'] ?? null,
            ];
        }

        return [
            'status' => $header['strStatus'] ?? null,
            'date' => $header['strStatusTransOn'] ?? null,
            'time' => $header['strStatusTransTime'] ?? null,
            'events' => $events,
        ];
    }

    public function proofOfDelivery(string $awb): array
    {
        $response = $this->px('epod_url', ['reference_number_list' => [$awb]]);
        $data = $response->json();
        if (!$response->ok() || !is_array($data) || $data === []
            || strtolower((string) ($data['status'] ?? '')) === 'error' || ($data['success'] ?? null) === false) {
            throw new DtdcException('DTDC proof of delivery is unavailable.');
        }

        return $data;
    }

    private function pullTracking(string $awb, string $token): Response
    {
        return $this->request()->withHeaders(['x-access-token' => $token])->post($this->url('tracking_url'), [
            'trkType' => 'cnno',
            'strcnno' => $awb,
            'addtnlDtl' => 'Y',
        ]);
    }

    private function authenticate(): string
    {
        if (blank(config('dtdc.tracking_username')) || blank(config('dtdc.tracking_password'))) {
            throw new DtdcException('DTDC tracking credentials are unavailable.');
        }
        try {
            $response = $this->request()->get($this->url('tracking_auth_url'), [
                'username' => config('dtdc.tracking_username'),
                'password' => config('dtdc.tracking_password'),
            ]);
        } catch (ConnectionException) {
            throw new DtdcException('DTDC tracking authentication is unavailable.');
        }

        $body = $response->json();
        $token = $response->header('x-access-token') ?: (is_array($body)
            ? ($body['token'] ?? $body['accessToken'] ?? $body['access_token'] ?? $body['access-token'] ?? '')
            : ($body ?? trim($response->body())));
        if (!$response->ok() || !is_string($token) || !preg_match('/^[A-Za-z0-9._~+\/=-]+$/D', $token)) {
            throw new DtdcException('DTDC tracking authentication failed.');
        }

        return $token;
    }

    private function px(string $endpoint, array $body): Response
    {
        if (blank(config('dtdc.api_key'))) {
            throw new DtdcException('DTDC account credentials are unavailable.');
        }
        return $this->request()->withHeaders(['api-key' => config('dtdc.api_key')])->post($this->url($endpoint), $body);
    }

    private function url(string $endpoint): string
    {
        $url = (string) config('dtdc.'.$endpoint);
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || !parse_url($url, PHP_URL_HOST)) {
            throw new DtdcException('DTDC requires a configured HTTPS endpoint.');
        }

        return $url;
    }

    private function request(): PendingRequest
    {
        return Http::acceptJson()->asJson()->withoutRedirecting()->connectTimeout(3)->timeout(8);
    }
}
