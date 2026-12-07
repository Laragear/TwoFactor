# Migration, morphs and table name

Read this when you edit the published migration, change the morph key type, or rename the table.

## The migration

`php artisan two-factor:install` publishes one migration that returns a customizable migration object:

```php
use Illuminate\Database\Schema\Blueprint;
use Laragear\TwoFactor\Models\TwoFactorAuthentication;

return TwoFactorAuthentication::migration()->with(function (Blueprint $table) {
    // $table->string('alias')->nullable();
});
```

The package builds the schema. Use `with()` to add columns, `afterUp()` to run code after the table is created and `beforeDown()` to run code before it is dropped. Each takes one or more closures that receive the `Blueprint`.

```php
return TwoFactorAuthentication::migration()
    ->afterUp(function (Blueprint $table) {
        $table->foreignId('authenticatable_id')->references('id')->on('users');
    })
    ->beforeDown(function (Blueprint $table) {
        $table->dropForeign(['authenticatable_id']);
    });
```

The table has a unique index named `two_factor_authenticatable_unique` on `authenticatable_type` and `authenticatable_id`. Each model row can own one 2FA record. A second insert for the same model throws `Illuminate\Database\UniqueConstraintViolationException`. Do not remove the index.

## Morph key type

The morph columns follow `Builder::$defaultMorphKeyType`. To change the type for this table only, use a property access or `morph()`:

```php
return TwoFactorAuthentication::migration()->morphUuid; // or morphUlid, morphNumeric

return TwoFactorAuthentication::migration()->morph('ulid', 'short_morph_index_name');
```

The second argument of `morph()` names the plain morph index. Use it when your database refuses long index names. The unique index keeps its own name.

If you add a foreign key to the morph column, set the same key type as the users table.

## Table name

The default table is `two_factor_authentications`. To change it, call `customize()` with the new name. Do it where the application boots, before any query, for example in `bootstrap/app.php`:

```php
use Illuminate\Foundation\Application;
use Laragear\TwoFactor\Models\TwoFactorAuthentication;

return Application::configure(basePath: dirname(__DIR__))
    ->booted(function () {
        TwoFactorAuthentication::customize('my_custom_table');
    })->create();
```

The published migration picks up the customized name on its own. `customize()` also takes a closure that receives the model, so you can set the connection or hidden attributes:

```php
TwoFactorAuthentication::customize(function (TwoFactorAuthentication $model) {
    $model->setTable('my_custom_table');
    $model->setConnection('mysql');
});
```

## Gotchas

- Do not set the table name with a static property. The old `$useTable` property does not exist.
- Do not extend a migration base class. The migration is the object that `TwoFactorAuthentication::migration()` returns.
- Installs that migrated before the unique index was added have no unique index. Add it with your own migration, after you delete the duplicate rows.
