# Php-Modbus-Query

A library for reading values via Modbus TCP.

* Reading registers (FC3 and FC4) - No support for reading coils or for writing
* TCP or UDP
* High level access: Specify the register and the data type, the request will be built automatically
* Supported data types: int16, uint16, int32, uint32, float32 (IEEE 754 binary32), null-terminated string, bytes
* Support for high/low word/byte first
* Compatible with PHP versions 5.6 to 8.5
* Single file library
* Licence: MIT

This project is inspired by [phpmodbus](https://github.com/krakorj/phpmodbus). It aims to provide an higher level api for reading data.
If you are looking for a more sophisticated modbus library, you may like [modbus-tcp-client](https://github.com/aldas/modbus-tcp-client).

There are two versions of the library.
 * ``modbus_query.php`` uses the PHP Socket extension (``socket_create()``, ``socket_read()``, ``socket_write()``)
 * ``modbus_query_stream.php`` uses PHP file and stream functions (``fsockopen()``, ``fread()``, ``fwrite()``)

Apart from the used network functions, these two versions are identical. If your PHP installation offers both function sets, you can use any of them, it won't make much of a difference.

## Example

```php
require_once dirname(__FILE__) . '/modbus_query.php'; 

$definition = array(
    array(
        'values' => array(
            array(
                'name' => 'Inverter_SerialNumber',
                'register' => 40052,
                'type' => 'string',
                'size' => 32
            ),
            array(
                'name' => 'Inverter_AC_Power_Value',
                'register' => 40083,
                'type' => 'int16'
            )
        )
    )
);

$modbus = new ModbusQuery();
$modbus->setDefinition($definition);
$modbus->connect('192.168.1.20');
$data = $modbus->readData();
$modbus->close();

var_dump($data);

// Example output:
// array(2) {
//   ["Inverter_SerialNumber"]=>
//   string(11) "Serial12345"
//   ["Inverter_AC_Power_Value"]=>
//   int(234)
// }
```

For a real world example, see [solaredge_example.php](solaredge_example.php).

## Documentation

### Overview

To fetch data from a modbus server, you need to do the following:
1. Create a new instance of ModbusQuery
2. Set a value definition with `setDefinition()` and connect to the server with `connect()` (the order of these two method calls does not matter)
3. Get the data with `readData()` (you can repeat this step as long as the connection is alive)
4. Close the connection with `close()` (if you skip this, it will be done by the destructor)

### Differnt port and UDP connection

The server port number defaults to 502. If you want to connect to a different port, you can specify the port number as second parameter of the `connect()` method.

By default, a TCP connection is used. If you want to use UDP, specify `'udp'` as third parameter of the `connect()` method.

### The definition format

#### Overview

The format of the value definiton (that is used as argument for the `setDefinition()` method) is as follows:

```php
array(
    <definition part 1>,
    <definition part 2>,
    <definition part 3>,
)
```

Each definition part will result in one modbus read transaction. For simple use cases, you will need only one definition part.

You need to use multiple definition parts if one of the following applies:
- You want to use multiple unit ids or function codes (Each read transaction can have only one unit id and one function code)
- You want to read registers over a big register number range (According to the modbus standard, each read transaction may request a maximum range of 124 registers. If such a limit applies to your modbus server, you need to split your value requests to multiple definition parts accordingly. No splitting will be applied automatically.)

#### Definition part

The format of a definition part is as follows:

```php
array(
    'unit' => 1,
    'function' => 3,
    'lowWordFirst' => false,
    'lowByteFirst' => false,
    'values' => array(
        <value specification 1>,
        <value specification 2>,
        <value specification 3>,
        ....
    )
)
```

|Key                         |Default       |Description                                                                                                                                                                                                                           |
|----------------------------|--------------|--------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
|unit                        |1             |The server unit to fetch the values from.                                                                                                                                                                                             |
|function                    |3             |The function code. Supported values are 3 and 4. (There is no validation on this, so you may use other function codes. But this will probably not work, since the requests will always be in the read register format of FC3 and FC4.)|
|lowWordFirst                |global setting|Sets the word order. See [word and byte order](#word-and-byte-order).                                                                                                                                                                 |
|lowByteFirst                |global setting|Sets the byte order. See [word and byte order](#word-and-byte-order).                                                                                                                                                                 |
|values                      |-             |A list of value specifications.                                                                                                                                                                                                       |

The 'values' key has no default value and must be present in each definition part. All other keys can be omited.

#### Value specification

The format of a value specification is as follows:

```php
array(
    'name' => 'SerialNumber',
    'register' => 40052,
    'type' => 'string',
    'size' => 32,
    'lowWordFirst' => false,
    'lowByteFirst' => false
)
```

|Key         |Default                |Description                                                                                                                                 |
|------------|-----------------------|--------------------------------------------------------------------------------------------------------------------------------------------|
|name        |-                      |A unique name that is used to return the fetched value.                                                                                     |
|register    |-                      |The register to fetch the value from. The register is 0 based (that means the number of the first register is 0, not 1).                    |
|type        |-                      |The data type conversion that will be applied on the received bytes. See [type conversions](#type-conversions) for more information.        |
|size        |-                      |The size of the data in bytes. This value is required for types `'string'` and `'raw'`. It is ignored and can be omited for all other types.|
|lowWordFirst|definition part setting|Sets the word order. See [word and byte order](#word-and-byte-order).                                                                       |
|lowByteFirst|definition part setting|Sets the byte order. See [word and byte order](#word-and-byte-order).                                                                       |

The 'name', 'register' and 'type' keys have no default and must be present in each value specification.

#### Type conversions

The server returns the data as a stream of bytes. You can apply a data type conversion to these bytes to get a native PHP value.
The available data type conversions are:

|type   |size   |PHP data type|Description                                                                                                                 |
|-------|-------|-------------|----------------------------------------------------------------------------------------------------------------------------|
|int16  |2 bytes|int          |A 16 bit signed integer                                                                                                     |
|uint16 |2 bytes|int          |A 16 bit unsigned integer                                                                                                   |
|int32  |4 bytes|int          |A 32 bit signed integer                                                                                                     |
|uint32 |4 bytes|int or float |A 32 bit unsigned integer; On 32 bit systems, big values will be converted to float                                         |
|float32|4 bytes|float        |A 32 bit float (IEEE 754 binary32)                                                                                          |
|string |-      |string       |A null terminated string. You need to specify a size in bytes.                                                              |
|raw    |-      |string       |Return the received data without conversion. Word and byte order settings are ignored.  You need to specify a size in bytes.|

### The response format

The format of the response (the return value of the `readData()` method) is as follows:

```php
array(
    'SerialNumber' => 'Serial12345',
    ...
)
```

It is an array with the names of the value specifications as keys and the fetched data as values.

### Word and byte order

Modbus data is stored in registers. Each register (or "word") consists of two bytes. The modbus specification does not define in which order the data is stored in these bytes and registers.

Suppose you want to store the number 1144201745 as a 32 bit integer. 1144201745 equals **68** * 2^24 + **51** * 2^16 + **34** * 2^8 + **17** * 2^0. Therefore, the number 1144201745 is stored in 4 bytes with these values: 68, 51, 34, 17. Or, if you write it in hexadecimal notation: 44, 33, 22, 11. Because modbus uses 2-byte registers (or "words"), these bytes are grouped to pairs: (44, 33), (22, 11).

There are four possibilities how these bytes could be (reasonably) ordered:

|data       |description                                   |
|-----------|----------------------------------------------|
|44 33 22 11|high word first, high byte first (big endian) |
|33 44 11 22|high word first, low byte first               |
|22 11 44 33|low word first, high byte first               |
|11 22 33 44|low word first, low byte first (little endian)|

When php-modbus-query converts bytes to int, float or string, it expects the data to be in high word first, high byte first order by default. If the modbus server uses low word first or low byte first, you need to change the settings accordingly. There are three possibilities to do this:

* Use `$modbus->lowWordFirst(true)` and `$modbus->lowByteFirst(true)` to change the order globally
* Use the `lowWordFirst` and `lowByteFirst` keys in the definition part and assign a boolean value to set an order that is different from the global order
* Use the `lowWordFirst` and `lowByteFirst` keys in the value specification and assign a boolean value to set an order that is different from the definition part order