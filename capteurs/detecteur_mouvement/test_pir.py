from gpiozero import MotionSensor
from signal import pause

pir = MotionSensor(17)

def mouvement_detecte():
    print("MOUVEMENT DETECTE")

def aucun_mouvement():
    print("Pas de mouvement")

pir.when_motion = mouvement_detecte
pir.when_no_motion = aucun_mouvement

print("Système prêt et à l'écoute...")
pause()
