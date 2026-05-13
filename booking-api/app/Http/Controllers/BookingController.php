<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        // dd($request);
        $bookings = $request->user()->bookings()->orderBy("starts_at")->get();

        return response()->json($bookings, 200);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): JsonResponse
    {
        $data = $request->validate([
            'room_name' => 'required|string|max:100',
            'starts_at' => 'required|date|after:now',
            'ends_at' => 'required|date|after:starts_at',
            'note' => 'nullable|string|max:500'
        ]);
        $booking = $request->user()->bookings()->create($data);

        return response()->json($booking, 200);

    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'room_name' => 'required|string|max:100',
            'starts_at' => 'required|date|after:now',
            'ends_at'   => 'required|date|after:starts_at',
            'note'      => 'nullable|string|max:500',
        ]);

        $conflict = Booking::where('room_name', $data['room_name'])
            ->where(function ($query) use ($data) {
                $query->where('starts_at', '<', $data['ends_at'])
                    ->where('ends_at', '>', $data['starts_at']);
            })
            ->exists();

        if ($conflict) {
            return response()->json([
                'message' => 'Комната уже занята в это время'
            ], 409);
        }

        $booking = $request->user()->bookings()->create($data);

        return response()->json($booking, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Booking $booking): JsonResponse
    {
        if ($booking->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Доступ запрещён.'], 403);
        }

        return response()->json($booking);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'room_name' => 'sometimes|string|max:100',
            'starts_at' => 'sometimes|date|after:now',
            'ends_at' => 'sometimes|date|after:starts_at',
            'note' => 'nullable|string|max:500',
        ]);

        $conflict = Booking::where('room_name', $data['room_name'] ?? $booking->room_name)
            ->where('id', '!=', $booking->id)
            ->where(function ($query) use ($data, $booking) {
                $start = $data['starts_at'] ?? $booking->starts_at;
                $end = $data['ends_at'] ?? $booking->ends_at;

                $query->where('starts_at', '<', $end)
                    ->where('ends_at', '>', $start);
            })
            ->exists();

        if ($conflict) {
            return response()->json([
                'message' => 'Комната занята в это время'
            ], 409);
        }

        $booking->update($data);

        return response()->json($booking);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Booking $booking): JsonResponse
    {
        if ($booking->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Доступ запрещён.'], 403);
        }

        $booking->delete();

        return response()->json(['message' => 'Бронирование отменено.']);
    }
}

