# Booking API

## Шаг 1. Создание проекта

```bash
composer create-project laravel/laravel booking-api
cd booking-api
```

## Шаг 1...

## Шаг 2. Установка Sanctum и настройка API-маршрутов

Sanctum — официальный пакет Laravel для авторизации по токенам. Именно его используют, когда фронтенд и бэкенд разделены: мобильные приложения, SPA, сторонние клиенты.

Начиная с Laravel 11, `routes/api.php` не создаётся автоматически, а Sanctum не входит в проект по умолчанию. Одна команда решает обе задачи сразу:

```bash
php artisan install:api
```

Команда выполняет три действия: устанавливает пакет `laravel/sanctum` через Composer, публикует миграцию (создаёт таблицу `personal_access_tokens`, в которой хранятся выданные токены), и создаёт файл `routes/api.php`, зарегистрировав его в `bootstrap/app.php`.

---

## Шаг 3. Подключение Sanctum к модели пользователя

Откройте `app/Models/User.php`. Найдите строку `use Illuminate\Notifications\Notifiable;` и добавьте рядом:

```php
use Laravel\Sanctum\HasApiTokens;
```

Затем добавьте `HasApiTokens` в список трейтов класса:

```php
class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    // остальной код не меняйте
}
```

Трейт добавляет в модель три вещи: метод `createToken()` для выдачи нового токена, метод `tokens()` для получения всех токенов пользователя, и метод `currentAccessToken()` для получения токена текущего запроса.

---

## Шаг 4. Создание модели и миграции для бронирований

Одна команда создаст сразу модель, миграцию и контроллер:

```bash
php artisan make:model Booking -mc
```

### Миграция — файл `database/migrations/..._create_bookings_table.php`

> Миграция и модель — это два **разных** файла в разных папках. Код ниже относится к миграции, не к модели.

Откройте файл в `database/migrations/`, название которого оканчивается на `_create_bookings_table.php`, и замените его содержимое целиком:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('room_name');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
```

Что здесь происходит:

- `foreignId('user_id')->constrained()` — создаёт внешний ключ на таблицу `users`
- `onDelete('cascade')` — при удалении пользователя его бронирования тоже удаляются
- `nullable()` — поле может быть пустым

### Модель — файл `app/Models/Booking.php`

> Это другой файл — модель Eloquent. Он находится в `app/Models/`, а не в `database/migrations/`.

Откройте `app/Models/Booking.php` и замените содержимое целиком:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    protected $fillable = [
        'user_id',
        'room_name',
        'starts_at',
        'ends_at',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at'   => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
```

`$fillable` — список полей, которые разрешено заполнять массово. Без него Laravel не позволит сохранять данные через `Booking::create([...])`.

Добавьте обратную связь в `app/Models/User.php` — метод, возвращающий все бронирования пользователя:

```php
use Illuminate\Database\Eloquent\Relations\HasMany;

public function bookings(): HasMany
{
    return $this->hasMany(Booking::class);
}
```

### Запуск миграций

```bash
php artisan migrate
```

Должны увидеть список выполненных миграций, в том числе `create_bookings_table` и `create_personal_access_tokens_table` (последняя была добавлена командой `install:api`).

---

## Шаг 5. Контроллер авторизации

```bash
php artisan make:controller AuthController
```

Откройте `app/Http/Controllers/AuthController.php` и напишите три метода:

```php
<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'                  => 'required|string|max:255',
            'email'                 => 'required|email|unique:users',
            'password'              => 'required|string|min:8|confirmed',
        ]);

        $user  = User::create([
            'name'     => $data['name'],
            'email'    => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'user'         => $user,
            'access_token' => $token,
            'token_type'   => 'Bearer',
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json([
                'message' => 'Неверный email или пароль.',
            ], 401);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'user'         => $user,
            'access_token' => $token,
            'token_type'   => 'Bearer',
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Вы вышли из системы.',
        ]);
    }
}
```

Обратите внимание на метод `validate()` — если данные не прошли проверку, Laravel автоматически вернёт ответ `422 Unprocessable Content` с описанием ошибок. Вручную ничего обрабатывать не нужно.

---

## Шаг 6. Контроллер бронирований

Откройте `app/Http/Controllers/BookingController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $bookings = $request->user()->bookings()->orderBy('starts_at')->get();

        return response()->json($bookings);
    }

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

    public function show(Request $request, Booking $booking): JsonResponse
    {
        if ($booking->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Доступ запрещён.'], 403);
        }

        return response()->json($booking);
    }

    public function update(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'room_name' => 'sometimes|string|max:100',
            'starts_at' => 'sometimes|date|after:now',
            'ends_at'   => 'sometimes|date|after:starts_at',
            'note'      => 'nullable|string|max:500',
        ]);

        $conflict = Booking::where('room_name', $data['room_name'] ?? $booking->room_name)
            ->where('id', '!=', $booking->id)
            ->where(function ($query) use ($data, $booking) {
                $start = $data['starts_at'] ?? $booking->starts_at;
                $end   = $data['ends_at'] ?? $booking->ends_at;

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

    public function destroy(Request $request, Booking $booking): JsonResponse
    {
        if ($booking->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Доступ запрещён.'], 403);
        }

        $booking->delete();

        return response()->json(['message' => 'Бронирование отменено.']);
    }
}
```

Правило `after:starts_at` в валидации `ends_at` гарантирует, что время окончания всегда позже времени начала. Правило `sometimes` означает, что поле не обязательно при обновлении — только если оно пришло, оно будет проверено.

---

## Шаг 7. Маршруты

Файл `routes/api.php` уже создан командой `install:api` из шага 2. Откройте его и замените содержимое:

```php
<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use Illuminate\Support\Facades\Route;

// Публичные маршруты — без токена
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login']);

// Защищённые маршруты — нужен токен в заголовке
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/bookings',          [BookingController::class, 'index']);
    Route::post('/bookings',         [BookingController::class, 'store']);
    Route::get('/bookings/{booking}',    [BookingController::class, 'show']);
    Route::put('/bookings/{booking}',    [BookingController::class, 'update']);
    Route::delete('/bookings/{booking}', [BookingController::class, 'destroy']);
});
```

Middleware `auth:sanctum` перехватывает запрос до контроллера и проверяет заголовок `Authorization: Bearer <token>`. Если токен невалидный или отсутствует — возвращает `401 Unauthenticated`.

---

## Шаг 7.5. Настройка ответа для неавторизованных запросов

По умолчанию Laravel при попытке обратиться к защищённому маршруту без токена пытается сделать редирект на маршрут с именем `login`. В браузерном приложении это нормально, но для API нужен JSON-ответ `401`, а не редирект.

Исправляется в `bootstrap/app.php`. Откройте файл и найдите метод `withExceptions`:

```php
->withExceptions(function (Exceptions $exceptions) {
    //
})
```

Замените его содержимое:

```php
->withExceptions(function (Exceptions $exceptions) {
    $exceptions->shouldRenderJsonWhen(function (Request $request) {
        return $request->is('api/*');
    });
})
```

Убедитесь, что в начале файла присутствует импорт — обычно он уже есть, но проверьте:

```php
use Illuminate\Http\Request;
```

Теперь любой запрос к маршрутам под префиксом `/api/` без токена будет получать:

```json
{
    "message": "Unauthenticated."
}
```

с кодом `401` — а не редирект.

Запустите сервер:

```bash
php artisan serve
```

Проверьте список маршрутов:

```bash
php artisan route:list
```

---

## Шаг 8. Тестирование в Postman

Запустите Postman и создайте новую коллекцию `Booking API`.

Для всех запросов установите заголовок:

```
Accept: application/json
```

Это важно: без него Laravel при ошибке вернёт HTML вместо JSON.

---

### 8.1. Регистрация

**Метод:** `POST`  
**URL:** `http://127.0.0.1:8000/api/register`  
**Body → raw → JSON:**

```json
{
    "name": "Иван Петров",
    "email": "ivan@example.com",
    "password": "password123",
    "password_confirmation": "password123"
}
```

Ожидаемый ответ (`201 Created`):

```json
{
    "user": {
        "id": 1,
        "name": "Иван Петров",
        "email": "ivan@example.com"
    },
    "access_token": "1|aBcDeFgHiJkLmNoP...",
    "token_type": "Bearer"
}
```

Скопируйте значение `access_token` — он понадобится в следующих запросах.

---

### 8.2. Вход

**Метод:** `POST`  
**URL:** `http://127.0.0.1:8000/api/login`  
**Body → raw → JSON:**

```json
{
    "email": "ivan@example.com",
    "password": "password123"
}
```

Каждый успешный вход создаёт новый токен. Старые токены продолжают работать, пока их не отозвать вручную.

---

### 8.3. Создание бронирования

**Метод:** `POST`  
**URL:** `http://127.0.0.1:8000/api/bookings`  
**Headers:**

```
Authorization: Bearer <ваш_токен>
Accept: application/json
```

**Body → raw → JSON:**

```json
{
    "room_name": "Переговорная A",
    "starts_at": "2026-06-15 10:00:00",
    "ends_at": "2026-06-15 11:30:00",
    "note": "Встреча с клиентом"
}
```

Ожидаемый ответ (`201 Created`):

```json
{
    "id": 1,
    "user_id": 1,
    "room_name": "Переговорная A",
    "starts_at": "2026-06-15T10:00:00.000000Z",
    "ends_at": "2026-06-15T11:30:00.000000Z",
    "note": "Встреча с клиентом",
    "created_at": "...",
    "updated_at": "..."
}
```

---

### 8.4. Список бронирований

**Метод:** `GET`  
**URL:** `http://127.0.0.1:8000/api/bookings`  
**Headers:** `Authorization: Bearer <ваш_токен>`

---

### 8.5. Обновление бронирования

**Метод:** `PUT`  
**URL:** `http://127.0.0.1:8000/api/bookings/1`  
**Headers:** `Authorization: Bearer <ваш_токен>`  
**Body → raw → JSON:**

```json
{
    "note": "Встреча с клиентом — перенесена на другой этаж"
}
```

Можно передавать только те поля, которые хотите изменить.

---

### 8.6. Удаление бронирования

**Метод:** `DELETE`  
**URL:** `http://127.0.0.1:8000/api/bookings/1`  
**Headers:** `Authorization: Bearer <ваш_токен>`

---

### 8.7. Выход

**Метод:** `POST`  
**URL:** `http://127.0.0.1:8000/api/logout`  
**Headers:** `Authorization: Bearer <ваш_токен>`

После этого токен становится недействительным. Повторите любой защищённый запрос с тем же токеном — должны получить `401`.

---

### 8.8. Проверка валидации

Попробуйте отправить запрос на создание бронирования с пустым телом или с `ends_at` раньше `starts_at`. Убедитесь, что API возвращает `422` с описанием ошибок:

```json
{
    "message": "The room name field is required.",
    "errors": {
        "room_name": ["The room name field is required."],
        "starts_at": ["The starts at field is required."]
    }
}
```

---

## Итоговая структура проекта

После выполнения задания ваш проект должен содержать следующие изменённые и созданные файлы:

```
app/
  Http/
    Controllers/
      AuthController.php      -- регистрация, вход, выход
      BookingController.php   -- CRUD бронирований
  Models/
    User.php                  -- добавлен HasApiTokens и связь bookings()
    Booking.php               -- модель бронирования

database/
  migrations/
    ..._create_bookings_table.php

routes/
  api.php                     -- все маршруты API
```

---

## Таблица эндпоинтов

| Метод  | Маршрут               | Описание                        | Авторизация |
|--------|-----------------------|---------------------------------|-------------|
| POST   | /api/register         | Регистрация нового пользователя | Нет         |
| POST   | /api/login            | Вход, выдача токена             | Нет         |
| POST   | /api/logout           | Выход, отзыв токена             | Да          |
| GET    | /api/bookings         | Список своих бронирований       | Да          |
| POST   | /api/bookings         | Создать бронирование            | Да          |
| GET    | /api/bookings/{id}    | Одно бронирование               | Да          |
| PUT    | /api/bookings/{id}    | Обновить бронирование           | Да          |
| DELETE | /api/bookings/{id}    | Удалить бронирование            | Да          |
