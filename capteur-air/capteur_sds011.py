import os
import time
import json
from sds011 import SDS011
import paho.mqtt.client as mqtt

PORT = os.getenv("SERIAL_PORT", "/dev/ttyUSB0")
BROKER = os.getenv("MQTT_BROKER", "mosquitto")
TOPIC_BASE = os.getenv("MQTT_TOPIC_BASE", "sensors/couloir-bts")
INTERVAL = int(os.getenv("READ_INTERVAL", "60"))

def main():
    client = mqtt.Client(mqtt.CallbackAPIVersion.VERSION1)
    client.connect(BROKER, 1883, 60)
    client.loop_start()

    sensor = SDS011(PORT)

    while True:
        try:
            pm25, pm10 = sensor.query()
            payload = json.dumps({"pm25": pm25, "pm10": pm10, "timestamp": time.time()})
            client.publish(f"{TOPIC_BASE}/pm25", pm25)
            client.publish(f"{TOPIC_BASE}/pm10", pm10)
            print(f"Publie: PM2.5={pm25} PM10={pm10}")
        except Exception as e:
            print(f"Erreur lecture capteur: {e}")

        time.sleep(INTERVAL)

if __name__ == "__main__":
    main()
