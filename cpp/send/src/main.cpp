#include <WiFi.h>
#include <WebServer.h>
#include <HTTPClient.h>
#include <Preferences.h>
#include <numeric>
#include <Servo.h>
#include <ESPmDNS.h>
#include <Adafruit_Sensor.h>
#include <DHT.h>
#include <DHT_U.h>

Servo kitchenWindowservo;
Servo BedroomWindowservo;
Servo BedroomCurtainsservo;
Servo Maindoorservo;

String postData;
Preferences pref;
//
const char *serverName = "http://192.168.1.10/connection/getData.php";

const char *ssid = "SABA-WIFI";
const char *password = "";
unsigned long lastTime = 0;
const unsigned long interval = 1UL * 60UL * 1000UL; // 1 minute
int fullValuemax  = 0;  // ADC reading when tank is full
int fullValue;    // ADC reading when tank is full
int fullValuemin ;    // ADC reading when tank is full
int mediumvalue;
int emptyValuemin = 2095 ;    // ADC reading when tank is empty
int emptyValue;    // ADC reading when tank is empty
int emptyValuemax ;    // ADC reading when tank is empty
float percentage; // Calculated water level percentage

// Pins values for devices in each room
int livingroom_decives[4] = {2, 5, 18};
int bedroom_decives[4] = {2, 13, 12};
int kitchen_decives[4] = {21, 22, 23, 19};
int maindoordevice = 4;

//============================================

//  Gas Sensor with ESP32
int gasSensorPin = 34; // Analog input pin
int sensorValue = 0;   // Variable to store raw ADC value
float per = 0.0;       // Percentage of gas concentration (optional)
//======================================================

// DHT sensor settings
#define DHTPIN 26     // DHT sensor data pin
#define DHTTYPE DHT11 // DHT 11 sensor type

DHT dht(DHTPIN, DHTTYPE); // Create a DHT sensor object with the specified pin and type

//===========================================

// Water level sensor pins

int sensorPin1 = 32; // Pin connected to the water level sensor for tank 1
int sensorPin2 = 33; // Pin connected to the water level sensor for tank 2
int waterPumpPin = 14; // Pin connected to the water pump
WebServer server(80); // Create a web server object that listens on port 80

void handleCommand(); // Function prototype for handling incoming commands
void sendData(String data, String serverName);
void connection();
void checklivingroomdevice(String room_id, String device_id, String status);
void checkbedroomdevice(String room_id, String device_id, String status);
void checkkitchendevice(String room_id, String device_id, String status);
void checkmaindoordevice(String room_id, String device_id, String status);
void checkWaterpump(String room_id, String device_id, String status);
float gassensortest();
float tempValue();
float humidityValue();
void sendsensorsdata();
float waterlevel1(int pin);
float waterlevel(int pin);

void setup()
{

    // Initialize device pins
    for (int i = 0; i < 4; i++)
    {
        pinMode(livingroom_decives[i], OUTPUT);
        digitalWrite(livingroom_decives[i], LOW);
    }

    for (int i = 0; i < 4; i++)
    {
        pinMode(kitchen_decives[i], OUTPUT);
        digitalWrite(kitchen_decives[i], LOW);
    }
    pinMode(waterPumpPin, OUTPUT);
    digitalWrite(waterPumpPin, LOW);

    kitchenWindowservo.attach(kitchen_decives[3]);   // window servo of kitchen
    BedroomWindowservo.attach(bedroom_decives[1]);   // window servo of bedroom
    BedroomCurtainsservo.attach(bedroom_decives[2]); // curtain servo of bedroom
    Maindoorservo.attach(maindoordevice);            // door servo

    pinMode(4, OUTPUT); // for testing purpose only
    dht.begin();

    connection();
    // Start mDNS responder
    if (!MDNS.begin("esp32"))
    { // hostname will be esp32.local
        Serial.println("Error starting mDNS");
    }
    else
    {
        Serial.println("mDNS responder started: http://esp32.local");
    }
    MDNS.addService("http", "tcp", 80);

    server.on("/command", handleCommand);
    server.begin();
    Serial.println("Server started");
}

void loop()
{
    server.handleClient(); // handle client requests

    // unsigned long startTime = millis();

    // Serial.println("unlistennig");
    delay(100);

    // if (millis() - lastTime >= interval)
    // {
    //     lastTime = millis();
    //     Serial.println("1 minute passed");
    Serial.println("");
    Serial.println("Data sent to the server");
    Serial.println("\n");

    digitalWrite(4, HIGH);
    delay(500);
    digitalWrite(4, LOW);
   

    sendsensorsdata();

    // }

    // unsigned long endTime = millis();
    // Serial.print("Time taken: ");
    // Serial.print(endTime - startTime);
    // Serial.println(" ms");
}

void handleCommand()
{
    Serial.println("listennig");
    String command = server.arg("command");
    String device_id = server.arg("device_id");
    String status = server.arg("status");
    String room_id = server.arg("room_id");

    checklivingroomdevice(room_id, device_id, status);
    checkbedroomdevice(room_id, device_id, status);
    checkkitchendevice(room_id, device_id, status);
    checkmaindoordevice(room_id, device_id, status);
    checkWaterpump(room_id, device_id, status);

    server.send(200, "text/plain", "Done");
    delay(1000);
}

void sendData(String data, String serverName)
{
    if (WiFi.status() == WL_CONNECTED) // Check if WiFi connection is established
    {
        HTTPClient http; // Create an HTTPClient object

        http.begin(serverName);                                              // Set the server URL
        http.addHeader("Content-Type", "application/x-www-form-urlencoded"); // Set the content type

        // Example data to send

        int httpResponseCode = http.POST(data); // Send the data

        if (httpResponseCode > 0) // Check if the request was successful
        {
            String response = http.getString(); // Get the server response
            Serial.println("Server Response: " + response);
        }
        else // If the request failed
        {
            Serial.print("Error code: ");
            Serial.println(httpResponseCode); // Print the error code
        }

        http.end(); // Close the HTTPClient object
    }
    else // If WiFi connection is not established
    {
        Serial.println("WiFi Disconnected");
    }
}

void connection()
{

    Serial.begin(115200);
    WiFi.begin(ssid, password);

    while (WiFi.status() != WL_CONNECTED)
    {
        delay(500);
        Serial.print(".");
    }

    Serial.println();
    Serial.print("ESP32 IP: ");
    Serial.println(WiFi.localIP());
}

/**
 * @brief Checks the received device data and controls the relevant devices in the living room.
 * @param room_id The room id of the device.
 * @param device_id The device id of the device.
 * @param status The status of the device.
 * @return void
 * @details This function checks the received device data and controls the relevant devices in the living room.
 * If the room id is 3 and the device id is 1, it controls the light.
 * If the room id is 3 and the device id is 2, it controls the fan.
 * If the room id is 3 and the device id is 3, it controls the curtains.
 */
void checklivingroomdevice(String room_id, String device_id, String status)
{

    if (room_id.toInt() == 3)
    {
        if (device_id.toInt() == 1)
        {
            Serial.print("Received device_id: ");
            Serial.println(device_id);
            Serial.println("Received status: ");
            Serial.println(status);

            if (status == "on")
            {
                digitalWrite(livingroom_decives[0], HIGH);
            }
            else if (status == "off")
            {
                digitalWrite(livingroom_decives[0], LOW);
            }
        }
        else if (device_id.toInt() == 2)
        {
            Serial.print("Received device_id: ");
            Serial.println(device_id);
            Serial.println("Received status: ");
            Serial.println(status);
            if (status == "on")
            {
                digitalWrite(livingroom_decives[1], HIGH);
            }
            else if (status == "off")
            {
                digitalWrite(livingroom_decives[1], LOW);
            }
        }
        else if (device_id.toInt() == 3)
        {
            Serial.print("Received device_id: ");
            Serial.println(device_id);
            Serial.println("Received status: ");
            Serial.println(status);
            if (status == "on")
            {
                digitalWrite(livingroom_decives[2], HIGH);
            }
            else if (status == "off")
            {
                digitalWrite(livingroom_decives[2], LOW);
            }
        }
    }
    else
    {
        return;
    }
}

/**
 * @brief Checks the received device data and controls the corresponding devices.
 * @param room_id The room id of the device.
 * @param device_id The device id of the device.
 * @param status The status of the device.
 * @return void
 * @details This function checks the received device data and controls the relevant devices in the bedroom.
 * If the room id is 2 and the device id is 10, it controls the light.
 * If the room id is 2 and the device id is 11, it controls the window.
 * If the room id is 2 and the device id is 12, it controls the curtains.
 */
void checkbedroomdevice(String room_id, String device_id, String status)
{

    if (room_id.toInt() == 2)
    {
        if (device_id.toInt() == 10) // light device of bedroom
        {
            Serial.print("Received device_id: ");
            Serial.println(device_id);
            Serial.println("Received status: ");
            Serial.println(status);

            if (status == "on")
            {
                digitalWrite(bedroom_decives[0], HIGH);
            }
            else if (status == "off")
            {
                digitalWrite(bedroom_decives[0], LOW);
            }
        }
        else if (device_id.toInt() == 11) // window device of bedroom
        {
            Serial.print("Received device_id: ");
            Serial.println(device_id);
            Serial.println("Received status: ");
            Serial.println(status);
            if (status == "on")
            {
                BedroomWindowservo.write(90);
            }
            else if (status == "off")
            {
                BedroomWindowservo.write(0);
            }
        }
        else if (device_id.toInt() == 12) // curtains device of bedroom
        {
            Serial.print("Received device_id: ");
            Serial.println(device_id);
            Serial.println("Received status: ");
            Serial.println(status);
            if (status == "on")
            {
                BedroomWindowservo.write(90);
                Serial.println("curtains opened");
            }
        }
        else if (status == "off")
        {
            BedroomWindowservo.write(0);
            Serial.println("curtains closed");
        }
    }
    else
    {
        return;
    }
}

/**
 * @brief Checks the kitchen device and updates its status accordingly
 * @param room_id The room ID of the device
 * @param device_id The device ID of the device
 * @param status The status of the device ("on" or "off")
 */

void checkkitchendevice(String room_id, String device_id, String status)
{

    if (room_id.toInt() == 1)
    {
        //============================================
        if (device_id.toInt() == 4) // light device of kitchen
        {
            Serial.print("Received device_id: ");
            Serial.println(device_id);
            Serial.println("Received status: ");
            Serial.println(status);

            if (status == "on")
            {
                digitalWrite(kitchen_decives[0], HIGH);
            }
            else if (status == "off")
            {
                digitalWrite(kitchen_decives[0], LOW);
            }
        }
        //============================================
        else if (device_id.toInt() == 5) // window device
        {
            Serial.print("Received device_id: ");
            Serial.println(device_id);
            Serial.println("Received status: ");
            Serial.println(status);
            if (status == "on")
            {
                kitchenWindowservo.write(90);
            }
            else if (status == "off")
            {
                kitchenWindowservo.write(0);
            }
        }
        //======================================================
        else if (device_id.toInt() == 6) // gas device of kitchen
        {
            Serial.print("Received device_id: ");
            Serial.println(device_id);
            Serial.println("Received status: ");
            Serial.println(status);
            if (status == "on")
            {
                digitalWrite(kitchen_decives[2], HIGH);
            }
            else if (status == "off")
            {
                digitalWrite(kitchen_decives[2], LOW);
            }
        }
        //======================================================
        else if (device_id.toInt() == 7) // refrigerator device of kitchen

        {
            Serial.print("Received device_id: ");
            Serial.println(device_id);
            Serial.println("Received status: ");
            Serial.println(status);
            if (status == "on")
            {
                digitalWrite(kitchen_decives[1], HIGH);
            }
            else if (status == "off")
            {
                digitalWrite(kitchen_decives[1], LOW);
            }
        }
    }
    else
    {
        return;
    }
}

void checkmaindoordevice(String room_id, String device_id, String status)
{

    if (room_id.toInt() == 4)
    {
        if (device_id.toInt() == 13)
        {
            Serial.print("Received device_id: ");
            Serial.println(device_id);
            Serial.println("Received status: ");
            Serial.println(status);

            if (status == "on")
            {
                Maindoorservo.write(90);
            }
            else if (status == "off")
            {
                Maindoorservo.write(0);
            }
        }
    }
}

/**
 * @brief Reads the gas sensor and calculates the gas concentration percentage
 * @return The gas concentration percentage
 * @details This function reads the gas sensor value using the analogRead() function, converts it to a voltage value, and then calculates the gas concentration percentage.
 * The result is printed to the serial monitor, and the function also detects high gas concentrations and prints a warning message if the value is above 1842.
 */
float gassensortest()
{

    sensorValue = analogRead(gasSensorPin);

    // Convert to voltage (assuming 3.3V reference)

    per = (sensorValue / 4095.0) * 100.0; // Optional: convert to percentage

    // Print results
    Serial.print("Raw ADC Value: ");
    +Serial.print(sensorValue);

    Serial.print("Percentage: ");
    Serial.print(per);
    Serial.println(" %");

    // Optional: threshold detection
    if (sensorValue > 1842)
    {
        Serial.println("⚠️ High gas concentration detected!");
    }

    return per;
}

/**
 * @brief Reads the temperature sensor and prints the value to the serial monitor
 * @return The temperature value in degrees Celsius
 * @details This function reads the temperature sensor value using the DHT library, and then prints the value to the serial monitor.
 */
float tempValue()
{
    float celsius = dht.readTemperature();
    Serial.print("Temperature: " + String(celsius) + " °C");
    return celsius;
}

/**
 * @brief Reads the humidity sensor and prints the value to the serial monitor
 * @return The humidity value in percentage
 * @details This function reads the humidity sensor value using the DHT library, and then prints the value to the serial monitor.
 */
float humidityValue()
{
    float humidity = dht.readHumidity();
    Serial.print("Humidity: " + String(humidity) + " %");
    return humidity;
}

/**
 * @brief Sends the sensor data to the server
 * @details This function sends the sensor data to the server using the sendData() function.
 * The data is formatted as a string with the device id, room id, and sensor value.
 * The function prints messages to the serial monitor to indicate that the data has been sent successfully.
 */
void sendsensorsdata()
{
    postData = "device_id=" + String(1) + "&room_id=1 &value=" + String(gassensortest()); // Replace with your data
    sendData(postData, serverName);
    Serial.println("gasvalue sent to the server ");

    postData = "device_id=" + String(2) + "&room_id=1 &value=" + String(tempValue()); // Replace with your data
    sendData(postData, serverName);
    Serial.println("temperature sent to the server ");

    postData = "device_id=" + String(3) + "&room_id=1 &value=" + String(humidityValue()); // Replace with your data
    sendData(postData, serverName);
    Serial.println("humidity sent to the server ");

    postData = "device_id=" + String(5) + "&room_id=5 &value=" + String(waterlevel(sensorPin1)); // Replace with your data
    sendData(postData, serverName);
    Serial.println("water level of tank 1 sent to the server ");

    postData = "device_id=" + String(6) + "&room_id=5 &value=" + String(waterlevel(sensorPin2)); // Replace with your data
    sendData(postData, serverName);
    Serial.println("water level of tank 2 sent to the server ");
}

float waterlevel1(int pin)
{
    int raw = analogRead(pin);
  Serial.println("ADC VALUE: " + String(raw));
  
  if(raw>fullValuemax )
  {
    fullValuemax=raw;
    Serial.println("full value updated: " + String(fullValuemax));
  }
   
  if(raw<emptyValuemin )
  {
    emptyValuemin=raw;
    Serial.println("empty value updated: " + String(emptyValuemin));
  }

   mediumvalue=(emptyValuemin+fullValuemax)/2 ;
  if(raw>mediumvalue){fullValuemin=min(fullValuemax,raw);}

    if(raw<mediumvalue){emptyValuemax=max(emptyValuemin,raw);}
    fullValue=(fullValuemin+fullValuemax)/2 ;
    fullValuemax=max(raw,fullValue);
    emptyValue=(emptyValuemin+emptyValuemax)/2 ;
    emptyValuemin=min(raw,emptyValue);
     Serial.println("full value updated: " + String(fullValue));
     Serial.println("empty value updated: " + String(emptyValue));
     Serial.println("medium value updated: " + String(mediumvalue));

  if(raw>emptyValue && raw<fullValue)
  {
   
    
     
     if(raw>mediumvalue){
  
   percentage= ((raw - mediumvalue) * 50.0) / (fullValue - mediumvalue) + 50.0;
     if(percentage>100){percentage=100;}
     else if(percentage<0){percentage=0;}

  Serial.print("Water Level: ");
  Serial.print(percentage);
  Serial.println(" %");
   return percentage;}
  else if(raw<mediumvalue){
percentage= ((raw - mediumvalue) * 50.0) / (mediumvalue - emptyValue)+50.0 ;
         if(percentage>100){percentage=100;}
     else if(percentage<0){percentage=0;}

  Serial.print("Water Level: ");
  Serial.print(percentage);
  Serial.println(" %");}
 return percentage;
  }
  else{
    if(raw<emptyValue && raw<mediumvalue)emptyValuemin=min(emptyValuemin,raw);
    if(raw>fullValue && raw>mediumvalue)fullValuemax=max(fullValuemax,raw);
     Serial.println("Water Level: Out of expected range");
        
    
  }

  return percentage; // Return -1 if the reading is out of expected range
  }




  float waterlevel11(int pin) {
    static int fullMax = 0;
    static int emptyMin = INT_MAX; // start very high

    int raw = analogRead(pin);
    Serial.println("ADC VALUE: " + String(raw));

    // Track min/max
    if (raw > fullMax) fullMax = raw;
    if (raw < emptyMin) emptyMin = raw;

    // Compute medium
    int mediumValue = (emptyMin + fullMax) / 2;

    // Derive calibrated values
    int fullValue  = (mediumValue + fullMax) / 2;
    int emptyValue = (emptyMin + mediumValue) / 2;

    Serial.println("full value: " + String(fullValue));
    Serial.println("empty value: " + String(emptyValue));
    Serial.println("medium value: " + String(mediumValue));

    float percentage = -1;

    if (raw >= emptyValue && raw <= fullValue) {
        if (raw >= mediumValue) {
            // Upper half → 50–100%
            percentage = ((raw - mediumValue) * 50.0) / (fullValue - mediumValue) + 50.0;
        } else {
            // Lower half → 0–50%
            percentage = ((raw - emptyValue) * 50.0) / (mediumValue - emptyValue);
        }

        // Clamp
        if (percentage < 0) percentage = 0;
        if (percentage > 100) percentage = 100;

        Serial.print("Water Level: ");
        Serial.print(percentage);
        Serial.println(" %");
    }

    return percentage;
}

float waterlevel(int pin) {
    static int fullMax = 0;
    static int emptyMin = 2095;

    int sumRaw = 0;
    int sumfull = 0;
    int sumempty = 0;
    // Take 10 readings for stability
    for (int i = 0; i < 10; i++) {
        int raw = analogRead(pin);
         delay(50); 
        Serial.println("ADC VALUE: " + String(raw));
        
        sumRaw += raw;
        
        // Track global min/max
        if (raw > fullMax && raw < 2095) fullMax = raw;
        sumfull += fullMax;
        if (raw < emptyMin && raw > 300) emptyMin = raw;
        sumempty += emptyMin;

         // small delay between samples
    }

    // Average of 10 readings
    int rawAvg = sumRaw / 10;
    Serial.println("ADC AVG VALUE: " + String(rawAvg));
    int fullAvg = sumfull / 10;
    Serial.println("full avg value: " + String(fullAvg));
    int emptyAvg = sumempty / 10;
    Serial.println("empty avg value: " + String(emptyAvg));

    // Overall medium
    int mediumValue = (emptyAvg + fullAvg) / 2;

    // Track ranges above/below medium
    static int fullMin = 2095, fullMaxSeen = 0;
    static int emptyMax = 0, emptyMinSeen = 2095;

   

   

 
    Serial.println("overall medium value: " + String(mediumValue));
    Serial.println("avg raw value: " + String(rawAvg));

    float percentage = -1;

    if (rawAvg >= emptyAvg && rawAvg <= fullAvg) {
        if (rawAvg >= mediumValue) {
            // Upper half → 50–100%
            percentage = ((rawAvg - mediumValue) * 50.0) / (fullAvg - mediumValue) + 50.0;
        } else {
            // Lower half → 0–50%
            percentage = ((rawAvg - emptyAvg) * 50.0) / (mediumValue - emptyAvg);
        }

        // Clamp
        if (percentage < 0) percentage = 0;
        if (percentage > 100) percentage = 100;

        Serial.print("Water Level: ");
        Serial.print(percentage);
        Serial.println(" %");
    } else {
        Serial.println("Water Level: Out of expected range");
    }

    return percentage;
}








void checkWaterpump(String room_id, String device_id, String status)
{
    if (room_id.toInt() == 5)
    {
        if (device_id.toInt() == 14)
        {
            Serial.print("Received device_id: ");
            Serial.println(device_id);
            Serial.println("Received status: ");
            Serial.println(status);

            if (status == "on")
            {
                digitalWrite(waterPumpPin, HIGH);
            }
            else if (status == "off")
            {
                digitalWrite(waterPumpPin, LOW);
            }
        }
    }
}


