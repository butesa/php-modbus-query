<?php
// The Php-Modbus-Query library (PHP Socket extension version)
// Version 1.0

class ModbusQuery {

    const ORDER_UNDEFINED = -1; // use the global settings
    const ORDER_DEFAULT = 0; // high word first, high byte first
    const ORDER_LOW_BYTE_FIRST = 1;
    const ORDER_LOW_WORD_FIRST = 2;

    /**
     * The socket object, when connected
     * null, when not connected
     * @var Socket|null
     */
    private $socket = null;

    /**
     * Connection read timeout in seconds, defaults to 5
     * @var int
     */
    private $timeoutSec = 5;

    /**
     * Data byte order, defaults to high byte first
     * @var int
     */
    private $byteOrder = self::ORDER_DEFAULT;

    /**
     * Data word order, defaults to high word first
     * @var int
     */
    private $wordOrder = self::ORDER_DEFAULT;

    /**
     * Counter for the transaction identifier
     * Min value is 0, max value is 65536 (uint16)
     * The counter is increased for each transaction
     * When reaching 65536, it starts again with 0
     * @var int
     */
    private $sequence = 0;

    /**
     * A list of values to be fetched from the server
     * @var list<array<string, mixed>>|null
     */
    private $definition = null;

    /**
     * Open a socket connection to the specified server
     * @param string $host An IP address or host name
     * @param int    $port The port, defaults to 502
     * @param string $type The protocol ('tcp' or 'udp'), defaults to 'tcp'
     * @return void
     */
    public function connect($host, $port = 502, $type = 'tcp') {
        switch ($type) {
            case 'tcp':
                $socket = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
                break;
            case 'udp':
                $socket = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
                break;
            default:
                throw new Exception("Unknown protocol '$type', should be 'tcp' or 'udp'");
        }

        if ($socket === false) {
            throw new Exception(socket_strerror(socket_last_error()));
        }

        $connectResult = @socket_connect($socket, $host, $port);
        if ($connectResult === false) {
            @socket_close($socket);
            throw new Exception(socket_strerror(socket_last_error($socket)));
        }

        $nonblockResult = @socket_set_nonblock($socket);
        if ($nonblockResult === false) {
            @socket_close($socket);
            throw new Exception(socket_strerror(socket_last_error($socket)));
        }

        $this->socket = $socket;
    }

    /**
     * Close an open socket connection
     * @return void
     */
    public function close() {
        if ($this->socket === null) {
            throw new Exception('Not connected');
        }

        @socket_close($this->socket);
        $this->socket = null;
    }

    /**
     * @return void
     */
    public function desctruct() {
        if ($this->socket !== null) {
            $this->close();
        }
    }

    /**
     * Set the connection read timeout in seconds
     * @param int $seconds
     * @return void
     */
    public function setTimeout($seconds) {
        $this->timeoutSec = $seconds;
    }

    /**
     * Set the data byte order
     * @param bool $lowFirst
     * @return void
     */
    public function setLowByteFirst($lowFirst) {
        $this->byteOrder = $lowFirst ? self::ORDER_LOW_BYTE_FIRST : self::ORDER_DEFAULT;
    }

    /**
     * Set the data word order
     * @param bool $lowFirst
     * @return void
     */
    public function setLowWordFirst($lowFirst) {
        $this->wordOrder = $lowFirst ? self::ORDER_LOW_WORD_FIRST : self::ORDER_DEFAULT;
    }

    /**
     * Set the list of values to be fetched from the server
     * @param list<array<string, mixed>> $definition
     * @return void
     */
    public function setDefinition($definition) {
        if (!is_array($definition)) {
            throw new Exception('$definition must be an array');
        }

        $this->definition = $definition;

        foreach ($this->definition as &$entry) {
            if (!is_array($entry)) {
                throw new Exception('Each definition entry must be an array');
            }

            if (!isset($entry['unit'])) {
                $entry['unit'] = 1;
            }
            if (!isset($entry['function'])) {
                $entry['function'] = 3;
            }

            $entryByteOrder = isset($entry['lowByteFirst']) ? ($entry['lowByteFirst'] ? self::ORDER_LOW_BYTE_FIRST : self::ORDER_DEFAULT) : self::ORDER_UNDEFINED;
            $entryWordOrder = isset($entry['lowWordFirst']) ? ($entry['lowWordFirst'] ? self::ORDER_LOW_WORD_FIRST : self::ORDER_DEFAULT) : self::ORDER_UNDEFINED;

            if (!isset($entry['values']) || !is_array($entry['values'])) {
                $this->definition = null;
                throw new Exception('Each definition entry must have a \'values\' key with an array value');
            }

            $minRegister = PHP_INT_MAX;
            $maxRegister = -1; // PHP_INT_MIN not available in PHP 5
            $maxRegisterType = null;
            $maxRegisterSize = 0;

            foreach ($entry['values'] as $value) {
                if (!is_array($value)) {
                    throw new Exception('Each value description entry must be an array');
                }

                if (!isset($value['name'])) {
                    throw new Exception('Each value description must have a \'name\' key');
                }

                if (!isset($value['register'])) {
                    throw new Exception('Each value description must have a \'register\' key');
                }

                if (!isset($value['type'])) {
                    throw new Exception('Each value description must have a \'type\' key');
                }

                if (($value['type'] === 'string' || $value['type'] === 'raw') && !isset($value['size'])) {
                    throw new Exception('Value descriptions with type \'string\' or \'raw\' must have a \'size\' key');
                }

                if ($minRegister > $value['register']) {
                    $minRegister = $value['register'];
                }

                if ($maxRegister < $value['register']) {
                    $maxRegister = $value['register'];
                    $maxRegisterType = $value['type'];
                    if ($maxRegisterType === 'string' || $maxRegisterType === 'raw') {
                        $maxRegisterSize = $value['size'];
                    }
                }
            }

            switch ($maxRegisterType) {
                case 'int16':
                case 'uint16':
                    $maxRegisterSize = 1;
                    break;

                case 'int32':
                case 'uint32':
                case 'float32':
                    $maxRegisterSize = 2;
                    break;

                case 'string':
                case 'raw':
                    // $maxRegisterSize is already set, nothing to do
                    break;

                default:
                    throw new Exception('Unsupported data type');
            }

            $registerCount = $maxRegister + $maxRegisterSize - $minRegister;
            $entry['request'] = "\x00\x00\x00\x06" . // protocol ID (Uint16, always 0) and length of following data (UInt16, always 6)
                    self::encodeUint8($entry['unit']) . // unit ID (UInt8)
                    self::encodeUint8($entry['function']) . // function code (UInt8)
                    self::encodeUint16($minRegister, self::ORDER_DEFAULT) . // address of first register (UInt16)
                    self::encodeUint16($registerCount, self::ORDER_DEFAULT); //number of registers (UInt16)
            $entry['responseSize'] = 2 * $registerCount;

            foreach ($entry['values'] as &$value) {
                // register size: 2 byte
                $value['offset'] = 2 * ($value['register'] - $minRegister);

                $value['byteOrder'] = isset($value['lowByteFirst']) ? ($value['lowByteFirst'] ? self::ORDER_LOW_BYTE_FIRST : self::ORDER_DEFAULT) : $entryByteOrder;
                $value['wordOrder'] = isset($value['lowWordFirst']) ? ($value['lowWordFirst'] ? self::ORDER_LOW_WORD_FIRST : self::ORDER_DEFAULT) : $entryWordOrder;
            }
            unset($value);
        }
        unset($entry);
    }

    /**
     * Fetch data from the server
     * Before using this function, you need to open the connection
     * and set a definition
     * @return array<string, mixed> The fetched data
     */
    public function readData() {
        if ($this->definition === null) {
            throw new Exception('Please set definition first.');
        }

        if ($this->socket === null) {
            throw new Exception('Please connect first.');
        }

        //
        // Send request
        //

        $writeBuffer = '';
        $transactions = array();

        foreach ($this->definition as $entry) {
            $this->sequence++;
            if ($this->sequence > 0xFFFF) {
                $this->sequence = 0;
            }
            $transactions[$this->sequence] = $entry;
            $writeBuffer .= self::encodeUint16($this->sequence, self::ORDER_DEFAULT) . $entry['request'];
        }

        socket_write($this->socket, $writeBuffer);

        //
        // Read response
        //

        $readBuffer = '';
        $state = false; // false=header, true=data
        $transaction = null;
        $result = array();
        $lastTime = time();
        $bufferIsReady = false;

        while (true) {
            if (!$bufferIsReady) {
                $read = @socket_read($this->socket, 4096);

                if ($read === false) {
                    if (time() - $lastTime > $this->timeoutSec) {
                        throw new Exception('timeout');
                    }

                    usleep(100000); // 100ms
                } else {
                    $readBuffer .= $read;
                    $bufferIsReady = true;
                }
            } elseif (!$state) {
                $transaction = $this->parseHeader($readBuffer, $transactions);

                if ($transaction === false) {
                    // header is incomplete
                    $bufferIsReady = false;
                } else {
                    // switch to data mode
                    $state = true;
                }
            } else {
                $success = $this->parseData($readBuffer, $transaction, $result);

                if (!$success) {
                    // data is incomplete
                    $bufferIsReady = false;
                } elseif (empty($transactions)) {
                    // end of response expected

                    if (strlen($readBuffer) !== 0) {
                        throw new Exception('The remote device sent more data than expected.');
                    }

                    break;
                } else {
                    // switch to header mode
                    $state = false;
                }
            }
        }

        return $result;
    }

    /**
     * Parse the header part of the next transaction response (9 bytes), which
     * is expected to be at the start of $readBuffer
     * Find the element of $transactions that matches this response
     * Afterwards, remove the parsed bytes from $readBuffer and the identified
     * transaction from $transactions
     * @param string $readBuffer The unprocessed bytes that are received
     *     from the server
     * @param array<int, array<string, mixed>> $transactions The transactions
     *     which have no response from the server yet
     * @return array<string, mixed>|false false, if not enough data in
     *     $readBuffer; the identified transaction if successful
     */
    private function parseHeader(&$readBuffer, &$transactions) {
        // Header content:
        // Uint16 transaction id
        // Uint16 protocol id (always 0)
        // Uint16 number of bytes to follow
        // Uint8  unit id
        // Uint8  function code
        // Uint8  number of bytes to follow

        if (strlen($readBuffer) < 9) {
            // header is incomplete
            return false;
        }

        $responseTransactionId = self::decodeUint16(substr($readBuffer, 0, 2), self::ORDER_DEFAULT);
        $responseProtocolId = self::decodeUint16(substr($readBuffer, 2, 2), self::ORDER_DEFAULT);
        $responseSize1 = self::decodeUint16(substr($readBuffer, 4, 2), self::ORDER_DEFAULT);
        $responseUnitId = self::decodeUint8(substr($readBuffer, 6, 1));
        $responseFunctionCode = self::decodeUint8(substr($readBuffer, 7, 1));
        $responseSize2 = self::decodeUint8(substr($readBuffer, 8, 1));

        if (!isset($transactions[$responseTransactionId])) {
            throw new Exception('Invalid transaction Id: ' . $responseTransactionId);
        }

        $transaction = $transactions[$responseTransactionId];
        unset($transactions[$responseTransactionId]);

        if ($responseProtocolId !== 0) {
            throw new Exception('Unexpected protocol id: expected 0, received ' . $responseProtocolId);
        }

        if ($responseUnitId !== $transaction['unit']) {
            throw new Exception('Unexpected unit id: expected ' . $transaction['unit'] . ', received ' . $responseUnitId);
        }

        if ($responseFunctionCode !== $transaction['function']) {
            throw new Exception('Unexpected function code: expected ' . $transaction['function'] . ', received ' . $responseFunctionCode);
        }

        if ($responseSize1 !== $responseSize2 + 3 || $responseSize2 !== $transaction['responseSize']) {
            throw new Exception('Unexpected data sizes: expected ' . ($transaction['responseSize'] + 3) . ' and ' . $transaction['responseSize'] . ', received ' . $responseSize1 . ' and ' . $responseSize2);
        }

        $readBuffer = substr($readBuffer, 9);

        return $transaction;
    }

    /**
     * Parse the data part of the current transaction response, which
     * is expected to be at the start of $readBuffer
     * Afterwards, remove the parsed bytes from $readBuffer
     * @param string $readBuffer The unprocessed bytes that are received
     *     from the server
     * @param array<string, mixed> $transaction The transaction information
     *     that was returned by {@link parseHeader()}
     * @param array<string, mixed> $result The parsed data
     * @return bool false, if not enough data in
     *     $readBuffer; true if successful
     */
    private function parseData(&$readBuffer, $transaction, &$result) {
        $size = $transaction['responseSize'];
        if (strlen($readBuffer) < $size) {
            // data is incomplete
            return false;
        }

        foreach ($transaction['values'] as $valueDefinition) {
            switch ($valueDefinition['type']) {
                case 'int16':
                    $resultValue = self::decodeInt16(substr($readBuffer, $valueDefinition['offset'], 2), $this->getOrder($valueDefinition));
                    break;

                case 'uint16':
                    $resultValue = self::decodeUint16(substr($readBuffer, $valueDefinition['offset'], 2), $this->getOrder($valueDefinition));
                    break;

                case 'int32':
                    $resultValue = self::decodeInt32(substr($readBuffer, $valueDefinition['offset'], 4), $this->getOrder($valueDefinition));
                    break;

                case 'uint32':
                    $resultValue = self::decodeUint32(substr($readBuffer, $valueDefinition['offset'], 4), $this->getOrder($valueDefinition));
                    break;

                case 'float32':
                    $resultValue = self::decodeFloat32(substr($readBuffer, $valueDefinition['offset'], 4), $this->getOrder($valueDefinition));
                    break;

                case 'string':
                    $resultValue = self::decodeString(substr($readBuffer, $valueDefinition['offset'], $valueDefinition['size']), $this->getOrder($valueDefinition));
                    break;

                case 'raw':
                    $resultValue = substr($readBuffer, $valueDefinition['offset'], $valueDefinition['size']);
                    break;

                default:
                    throw new Exception('Unsupported data type');
            }

            $result[$valueDefinition['name']] = $resultValue;
        }

        $readBuffer = substr($readBuffer, $size);
        return true;
    }

    /**
     * Calculates the word and byte order for the given value definition
     * @param array<string, mixed> $valueDefinition
     * @return int
     */
    private function getOrder($valueDefinition) {
        $valueByteOrder = $valueDefinition['byteOrder'];
        $valueWordOrder = $valueDefinition['wordOrder'];

        return ($valueByteOrder === self::ORDER_UNDEFINED ? $this->byteOrder : $valueByteOrder) | ($valueWordOrder === self::ORDER_UNDEFINED ? $this->wordOrder : $valueWordOrder);
    }

    /**
     * Convert a php integer into a 1 byte string using uint8 format
     * @param int $int
     * @return string
     */
    public static function encodeUint8($int) {
        return chr($int);
    }

    /**
     * Convert a php integer into a 2 byte string using uint16 format
     * @param int $int
     * @param int $order One of the word-and-byte-order constants
     * @return string
     */
    public static function encodeUint16($int, $order) {
        if (($order & self::ORDER_LOW_BYTE_FIRST) === 0) {
            return chr(($int >> 8) & 0xFF) . chr($int & 0xFF);
        } else {
            return chr($int & 0xFF) . chr(($int >> 8) & 0xFF);
        }
    }

    /**
     * Convert a 4 byte string into a php integer
     * The byte string will be treated as int32 on 32 bit systems and as uint32
     * on 64 bit systems
     * @param string $bytes
     * @param int $order One of the word-and-byte-order constants
     * @return int
     */
    private static function decode32($bytes, $order) {
        if (($order & self::ORDER_LOW_WORD_FIRST) === 0) {
            if (($order & self::ORDER_LOW_BYTE_FIRST) === 0) {
                return (ord($bytes[0]) << 24) | (ord($bytes[1]) << 16) | (ord($bytes[2]) << 8) | ord($bytes[3]);
            } else {
                return (ord($bytes[1]) << 24) | (ord($bytes[0]) << 16) | (ord($bytes[3]) << 8) | ord($bytes[2]);
            }
        } else {
            if (($order & self::ORDER_LOW_BYTE_FIRST) === 0) {
                return (ord($bytes[2]) << 24) | (ord($bytes[3]) << 16) | (ord($bytes[0]) << 8) | ord($bytes[1]);
            } else {
                return (ord($bytes[3]) << 24) | (ord($bytes[2]) << 16) | (ord($bytes[1]) << 8) | ord($bytes[0]);
            }
        }
    }

    /**
     * Convert a 2 byte string (int16 format) into a php integer
     * @param string $bytes
     * @param int $order One of the word-and-byte-order constants
     * @return int
     */
    public static function decodeInt16($bytes, $order) {
        if (($order & self::ORDER_LOW_BYTE_FIRST) === 0) {
            $value = (ord($bytes[0]) << 8) | ord($bytes[1]);
        } else {
            $value = (ord($bytes[1]) << 8) | ord($bytes[0]);
        }
        if (($value & 0x8000) !== 0) {
            return -(~$value & 0xFFFF) - 1;
        } else {
            return $value;
        }
    }

    /**
     * Convert a 4 byte string (int32 format) into a php integer
     * @param string $bytes
     * @param int $order One of the word-and-byte-order constants
     * @return int
     */
    public static function decodeInt32($bytes, $order) {
        $value = self::decode32($bytes, $order);
        if (PHP_INT_SIZE > 4 && ($value & 0x80000000) !== 0) {
            return -(~$value & 0xFFFFFFFF) - 1;
        } else {
            return $value;
        }
    }

    /**
     * Convert a 1 byte string (uint8 format) into a php integer
     * @param string $byte
     * @return int
     */
    public static function decodeUint8($byte) {
        return ord($byte);
    }

    /**
     * Convert a 2 byte string (uint16 format) into a php integer
     * @param string $bytes
     * @param int $order One of the word-and-byte-order constants
     * @return int
     */
    public static function decodeUint16($bytes, $order) {
        if (($order & self::ORDER_LOW_BYTE_FIRST) === 0) {
            return (ord($bytes[0]) << 8) | ord($bytes[1]);
        } else {
            return (ord($bytes[1]) << 8) | ord($bytes[0]);
        }
    }

    /**
     * Convert a 4 byte string (uint32 format) into a php integer
     * On 32 bit systems, the return value will be a float if too big for the
     * integer data type
     * @param string $bytes
     * @param int $order One of the word-and-byte-order constants
     * @return int|float
     */
    public static function decodeUint32($bytes, $order) {
        $value = self::decode32($bytes, $order);
        if (PHP_INT_SIZE === 4 && ($value & 0x80000000) !== 0) {
            return (0x7FFFFFFF & $value) + 0x80000000; // automatic float conversion
        } else {
            return $value;
        }
    }

    // IEEE 754 binary32

    /**
     * Convert a 4 byte string (IEEE 754 binary32 format) into a php float
     * @param string $bytes
     * @param int $order One of the word-and-byte-order constants
     * @return float
     */
    public static function decodeFloat32($bytes, $order) {
        $value = self::decode32($bytes, $order);

        $sign = (($value & 0x80000000) === 0 ? 1 : -1);
        $exponent = (($value & 0x7F800000) >> 23) - 150;
        $mantissa = 0x00800000 | ($value & 0x007FFFFF);

        return $sign * (2 ** $exponent) * $mantissa;
    }

    /**
     * Rearange the characters of the input string according to the
     * specified word-and-byte-order
     * @param string $bytes
     * @param int $order One of the word-and-byte-order constants
     * @return string
     */
    public static function decodeString($bytes, $order) {
        $lowWordFirst = ($order & self::ORDER_LOW_WORD_FIRST) !== 0;
        $lowByteFirst = ($order & self::ORDER_LOW_BYTE_FIRST) !== 0;

        if ($lowWordFirst) {
            $bytes = strrev($bytes);
        }

        if ($lowWordFirst !== $lowByteFirst) {
            $len = strlen($bytes);
            for ($i = 1; $i < $len; $i += 2) {
                $temp = $bytes[$i - 1];
                $bytes[$i - 1] = $bytes[$i];
                $bytes[$i] = $temp;
            }
        }

        $nullpos = strpos($bytes, "\0");
        if ($nullpos !== false) {
            $bytes = substr($bytes, 0, $nullpos);
        }

        return $bytes;
    }
}
