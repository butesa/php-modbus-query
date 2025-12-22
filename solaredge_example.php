<?php
// PHP-Modbus-Query usage example for SolarEdge photovoltaic inverters with
// attached battery and external meter
// Inverter and meter data is available according to the SunSpec protocol
// Battery data uses a non-standard protocol
// Tested with SolarEdge SE5K-RWB48
// Version 1.0

require('modbus_query.php');

$definition = array(
    array(
        'unit' => 1, // default value, can be omitted
        'function' => 3, // default value, can be omitted
        'values' => array(
            array(
                'name' => 'Inverter_Manufacturer',
                'register' => 40004,
                'type' => 'string',
                'size' => 32
            ),
            array(
                'name' => 'Inverter_AC_Power_Value',
                'register' => 40083,
                'type' => 'int16'
            ),
            array(
                'name' => 'Inverter_AC_Power_ScaleFactor',
                'register' => 40084,
                'type' => 'int16'
            ),
            array(
                'name' => 'Inverter_AC_Energy_Value',
                'register' => 40093,
                'type' => 'uint32'
            ),
            array(
                'name' => 'Inverter_AC_Energy_ScaleFactor',
                'register' => 40095,
                'type' => 'uint16'
            ),
            array(
                'name' => 'Inverter_State',
                'register' => 40107,
                'type' => 'uint16'
            )
        )
    ),
    array(
        'values' => array(
            array(
                'name' => 'Meter_AC_Power_Value',
                'register' => 40206,
                'type' => 'int16'
            ),
            array(
                'name' => 'Meter_Power_ScaleFactor',
                'register' => 40210,
                'type' => 'int16'
            ),
            array(
                'name' => 'Meter_Energy_Exported_Value',
                'register' => 40226,
                'type' => 'uint32'
            ),
            array(
                'name' => 'Meter_Energy_Imported_Value',
                'register' => 40234,
                'type' => 'uint32'
            ),
            array(
                'name' => 'Meter_Energy_ScaleFactor',
                'register' => 40242,
                'type' => 'int16'
            )
        )
    ),
    array(
        'lowWordFirst' => true,
        'values' => array(
            array(
                'name' => 'Batt_Power',
                'register' => 0xe174,
                'type' => 'float32'
            ),
            array(
                'name' => 'Batt_Energy',
                'register' => 0xe180,
                'type' => 'float32'
            ),
            array(
                'name' => 'Batt_Energy_Percent',
                'register' => 0xe184,
                'type' => 'float32'
            )
        )
    )
);

$modbus = new ModbusQuery();

$modbus->setDefinition($definition);

// port 502 and protocol tcp are the default values and can be omitted
$modbus->connect('192.168.1.20', 502, 'tcp');

printData($modbus->readData());
sleep(5);
printData($modbus->readData());

$modbus->close();

function printData($data) {
    echo 'raw modbus data' . PHP_EOL;
    echo '===============' . PHP_EOL;

    foreach ($data as $key => $value) {
        printValue($key, $value);
    }

    echo PHP_EOL;

    echo 'readable data' . PHP_EOL;
    echo '=============' . PHP_EOL;

    printValue('local time', date('H:i:s'));
    printEnergyFlow('inverter', 'house', $data['Inverter_AC_Power_Value'] * (10 ** $data['Inverter_AC_Power_ScaleFactor']));
    printValue('inverter -> house (sum)', $data['Inverter_AC_Energy_Value'] * (10 ** $data['Inverter_AC_Energy_ScaleFactor']), 'Wh');
    printEnergyFlow('house', 'grid', $data['Meter_AC_Power_Value'] * (10 ** $data['Meter_Power_ScaleFactor']));
    printValue('house -> grid (sum)', $data['Meter_Energy_Exported_Value'] * (10 ** $data['Meter_Energy_ScaleFactor']), 'Wh');
    printValue('grid -> house (sum)', $data['Meter_Energy_Imported_Value'] * (10 ** $data['Meter_Energy_ScaleFactor']), 'Wh');
    printEnergyFlow('inverter', 'battery', $data['Batt_Power']);
    printValue('battery capacity', $data['Batt_Energy'], 'Wh');
    printValue('battery level', $data['Batt_Energy_Percent'], '%');

    echo PHP_EOL;
}

function printValue($name, $value, $unit = null) {
    echo '  ';
    echo str_pad($name . ':', 32);
    echo is_float($value) ? (int) round($value, 2) : $value;
    if ($unit !== null) {
        echo $unit;
    }
    echo PHP_EOL;
}

function printEnergyFlow($from, $to, $value) {
    if ($to >= $from) {
        printValue($from . ' -> ' . $to, $value, 'W');
    } else {
        printValue($to . ' -> ' . $from, -$value, 'W');
    }
}

// Example output:
//  
//raw modbus data
//===============
//  Inverter_Manufacturer:          SolarEdge 
//  Inverter_AC_Power_Value:        -9329
//  Inverter_AC_Power_ScaleFactor:  -2
//  Inverter_AC_Energy_Value:       4789108
//  Inverter_AC_Energy_ScaleFactor: 0
//  Inverter_State:                 5
//  Meter_AC_Power_Value:           -5705
//  Meter_Power_ScaleFactor:        -1
//  Meter_Energy_Exported_Value:    86202100
//  Meter_Energy_Imported_Value:    535391300
//  Meter_Energy_ScaleFactor:       -2
//  Batt_Power:                     0
//  Batt_Energy:                    9123
//  Batt_Energy_Percent:            52
//
//readable data
//=============
//  local time:                     19:57:23
//  house -> inverter:              93W
//  inverter -> house (sum):        4789108Wh
//  grid -> house:                  570W
//  house -> grid (sum):            862021Wh
//  grid -> house (sum):            5353913Wh
//  battery -> inverter:            0W
//  battery capacity:               9123Wh
//  battery level:                  52%
//
//raw modbus data
//===============
//  Inverter_Manufacturer:          SolarEdge 
//  Inverter_AC_Power_Value:        -8126
//  Inverter_AC_Power_ScaleFactor:  -2
//  Inverter_AC_Energy_Value:       4789108
//  Inverter_AC_Energy_ScaleFactor: 0
//  Inverter_State:                 5
//  Meter_AC_Power_Value:           -5710
//  Meter_Power_ScaleFactor:        -1
//  Meter_Energy_Exported_Value:    86202100
//  Meter_Energy_Imported_Value:    535391500
//  Meter_Energy_ScaleFactor:       -2
//  Batt_Power:                     0
//  Batt_Energy:                    9123
//  Batt_Energy_Percent:            52
//
//readable data
//=============
//  local time:                     19:57:28
//  house -> inverter:              81W
//  inverter -> house (sum):        4789108Wh
//  grid -> house:                  571W
//  house -> grid (sum):            862021Wh
//  grid -> house (sum):            5353915Wh
//  battery -> inverter:            0W
//  battery capacity:               9123Wh
//  battery level:                  52%
//
