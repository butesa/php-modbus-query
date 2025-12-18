<?php
// Simple test file to check the value-to-bytes and bytes-to-value
// conversion functions of Php-Modbus-Query

require('modbus_query.php');

define('ORDER_HBF', ModbusQuery::ORDER_DEFAULT); 
define('ORDER_LBF', ModbusQuery::ORDER_LOW_BYTE_FIRST); 

define('ORDER_HWF_HBF', ModbusQuery::ORDER_DEFAULT); 
define('ORDER_HWF_LBF', ModbusQuery::ORDER_LOW_BYTE_FIRST); 
define('ORDER_LWF_HBF', ModbusQuery::ORDER_LOW_WORD_FIRST); 
define('ORDER_LWF_LBF', ModbusQuery::ORDER_LOW_WORD_FIRST | ModbusQuery::ORDER_LOW_BYTE_FIRST); 

/**
 * Checks if $value1 and $value2 are equal.
 * The result is echo'd
 * @param string $title  The title of the check
 * @param mixed  $value1 Comparission value 1
 * @param mixed  $value2 Comparission value 2
 * @return void
 */
function check($title, $value1, $value2) {
    if ($value1 === $value2) {
        echo 'Ok: ' . $title . ' (' . $value1 . ')' . PHP_EOL;
    } else {
        echo 'Error: ' . $title . ' (' . $value1 . ', ' . $value2 . ')' . PHP_EOL;
    }
}

check('encodeUint8 12', bin2hex(ModbusQuery::encodeUint8(12)), '0c');
check('encodeUint8 200', bin2hex(ModbusQuery::encodeUint8(200)), 'c8');

check('encodeUint16 12', bin2hex(ModbusQuery::encodeUint16(12, ORDER_HBF)), '000c');
check('encodeUint16 50000', bin2hex(ModbusQuery::encodeUint16(50000, ORDER_HBF)), 'c350');
check('encodeUint16 8721 H', bin2hex(ModbusQuery::encodeUint16(8721, ORDER_HBF)), '2211');
check('encodeUint16 8721 L', bin2hex(ModbusQuery::encodeUint16(8721, ORDER_LBF)), '1122');

check('decodeInt16 12', ModbusQuery::decodeInt16(hex2bin('000c'), ORDER_HBF), 12);
check('decodeInt16 20000', ModbusQuery::decodeInt16(hex2bin('4e20'), ORDER_HBF), 20000);
check('decodeInt16 -20000', ModbusQuery::decodeInt16(hex2bin('b1e0'), ORDER_HBF), -20000);
check('decodeInt16 8721 H', ModbusQuery::decodeInt16(hex2bin('2211'), ORDER_HBF), 8721);
check('decodeInt16 8721 L', ModbusQuery::decodeInt16(hex2bin('1122'), ORDER_LBF), 8721);

check('decodeInt32 12', ModbusQuery::decodeInt32(hex2bin('0000000c'), ORDER_HWF_HBF), 12);
check('decodeInt32 2000000000', ModbusQuery::decodeInt32(hex2bin('77359400'), ORDER_HWF_HBF), 2000000000);
check('decodeInt32 -2000000000', ModbusQuery::decodeInt32(hex2bin('88ca6c00'), ORDER_HWF_HBF), -2000000000);
check('decodeInt32 1144201745 HH', ModbusQuery::decodeInt32(hex2bin('44332211'), ORDER_HWF_HBF), 1144201745);
check('decodeInt32 1144201745 HL', ModbusQuery::decodeInt32(hex2bin('33441122'), ORDER_HWF_LBF), 1144201745);
check('decodeInt32 1144201745 LH', ModbusQuery::decodeInt32(hex2bin('22114433'), ORDER_LWF_HBF), 1144201745);
check('decodeInt32 1144201745 LL', ModbusQuery::decodeInt32(hex2bin('11223344'), ORDER_LWF_LBF), 1144201745);

check('decodeUint16 12', ModbusQuery::decodeUint16(hex2bin('000c'), ORDER_HBF), 12);
check('decodeUint16 20000', ModbusQuery::decodeUint16(hex2bin('4e20'), ORDER_HBF), 20000);
check('decodeUint16 40000', ModbusQuery::decodeUint16(hex2bin('9C40'), ORDER_HBF), 40000);
check('decodeUint16 8721 H', ModbusQuery::decodeUint16(hex2bin('2211'), ORDER_HBF), 8721);
check('decodeUint16 8721 L', ModbusQuery::decodeUint16(hex2bin('1122'), ORDER_LBF), 8721);

check('decodeUint32 12', ModbusQuery::decodeUint32(hex2bin('0000000c'), ORDER_HWF_HBF), 12);
check('decodeUint32 2000000000', ModbusQuery::decodeUint32(hex2bin('77359400'), ORDER_HWF_HBF), 2000000000);
check('decodeUint32 4000000000', ModbusQuery::decodeUint32(hex2bin('ee6b2800'), ORDER_HWF_HBF), 4000000000);
check('decodeUint32 1144201745 HH', ModbusQuery::decodeUint32(hex2bin('44332211'), ORDER_HWF_HBF), 1144201745);
check('decodeUint32 1144201745 HL', ModbusQuery::decodeUint32(hex2bin('33441122'), ORDER_HWF_LBF), 1144201745);
check('decodeUint32 1144201745 LH', ModbusQuery::decodeUint32(hex2bin('22114433'), ORDER_LWF_HBF), 1144201745);
check('decodeUint32 1144201745 LL', ModbusQuery::decodeUint32(hex2bin('11223344'), ORDER_LWF_LBF), 1144201745);

check('decodeFloat32 3.7', round(ModbusQuery::decodeFloat32(hex2bin('cccd406c'), ORDER_LWF_HBF), 6), 3.7);
check('decodeFloat32 40000000', round(ModbusQuery::decodeFloat32(hex2bin('96804c18'), ORDER_LWF_HBF), 6), 40000000.0);
check('decodeFloat32 -0.000674', round(ModbusQuery::decodeFloat32(hex2bin('af60ba30'), ORDER_LWF_HBF), 6), -0.000674);
check('decodeFloat32 716.532288 HH', round(ModbusQuery::decodeFloat32(hex2bin('44332211'), ORDER_HWF_HBF), 6), 716.532288);
check('decodeFloat32 716.532288 HL', round(ModbusQuery::decodeFloat32(hex2bin('33441122'), ORDER_HWF_LBF), 6), 716.532288);
check('decodeFloat32 716.532288 LH', round(ModbusQuery::decodeFloat32(hex2bin('22114433'), ORDER_LWF_HBF), 6), 716.532288);
check('decodeFloat32 716.532288 LL', round(ModbusQuery::decodeFloat32(hex2bin('11223344'), ORDER_LWF_LBF), 6), 716.532288);

check('decodeString Hello World HH', ModbusQuery::decodeString("Hello World\0\0\0\0\0", ORDER_HWF_HBF), 'Hello World');
check('decodeString Hello World HL', ModbusQuery::decodeString("eHll ooWlr\0d\0\0\0\0", ORDER_HWF_LBF), 'Hello World');
check('decodeString Hello World LH', ModbusQuery::decodeString("\0\0\0\0d\0rlWoo llHe", ORDER_LWF_HBF), 'Hello World');
check('decodeString Hello World LL', ModbusQuery::decodeString("\0\0\0\0\0dlroW olleH", ORDER_LWF_LBF), 'Hello World');
