from sds011 import SDS011

sensor = SDS011('/dev/ttyUSB0')
pm25, pm10 = sensor.query()
print(f"PM2.5: {pm25} µg/m³")
print(f"PM10: {pm10} µg/m³")
