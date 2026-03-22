;(function(){
  var C = [
    { id:'prog_primer_entrenamiento', category:'progreso', title:'Primer entrenamiento', description:'Completa tu primera rutina.', metric:'routinesCompleted', threshold:1, rarity:'common' },
    { id:'prog_constancia_inicial', category:'progreso', title:'Constancia inicial', description:'Completa 3 rutinas.', metric:'routinesCompleted', threshold:3, rarity:'common' },
    { id:'prog_ritmo_constante', category:'progreso', title:'Ritmo constante', description:'Completa 7 rutinas.', metric:'routinesCompleted', threshold:7, rarity:'rare' },
    { id:'prog_10_sesiones', category:'progreso', title:'Primeras 10 Sesiones', description:'Completaste tus primeras 10 sesiones.', metric:'routinesCompleted', threshold:10, rarity:'rare' },
    { id:'prog_30_sesiones', category:'progreso', title:'30 Sesiones', description:'Completa 30 rutinas.', metric:'routinesCompleted', threshold:30, rarity:'epic' },
    { id:'prog_imparable', category:'progreso', title:'Imparable', description:'Completa 30 rutinas.', metric:'routinesCompleted', threshold:30, rarity:'legendary' },
    { id:'disc_sin_excusas', category:'disciplina', title:'Sin excusas', description:'Entrena 3 días seguidos.', metric:'routinesStreak', threshold:3, rarity:'common' },
    { id:'disc_semana_completa', category:'disciplina', title:'Semana Completa', description:'Entrenaste todos los días planificados de la semana.', metric:'routinesStreak', threshold:7, rarity:'rare' },
    { id:'disc_habito_creado', category:'disciplina', title:'Hábito creado', description:'Entrena 7 días consecutivos.', metric:'routinesStreak', threshold:7, rarity:'epic' },
    { id:'disc_acero', category:'disciplina', title:'Disciplina de acero', description:'14 días seguidos sin fallar.', metric:'routinesStreak', threshold:14, rarity:'legendary' },
    { id:'disc_mes_constante', category:'disciplina', title:'Mes Constante', description:'30 días seguidos entrenando.', metric:'routinesStreak', threshold:30, rarity:'legendary' },
    { id:'expl_primer_paso', category:'exploracion', title:'Primer paso', description:'Visualiza una técnica de ejercicio.', metric:'techniquesViewed', threshold:1, rarity:'common' },
    { id:'expl_aprendiz_curioso', category:'exploracion', title:'Aprendiz curioso', description:'Visualiza 5 técnicas distintas.', metric:'techniquesViewed', threshold:5, rarity:'rare' },
    { id:'expl_conocimiento_poder', category:'exploracion', title:'Conocimiento es poder', description:'Visualiza 10 técnicas.', metric:'techniquesViewed', threshold:10, rarity:'epic' },
    { id:'expl_probar_rutina_nueva', category:'exploracion', title:'Nueva Rutina', description:'Prueba una rutina nueva.', metric:'routinesCompleted', threshold:1, rarity:'rare' },
    { id:'expl_variedad_semanal', category:'exploracion', title:'Variedad Semanal', description:'Explora técnicas variadas en la semana.', metric:'techniquesViewed', threshold:7, rarity:'rare' },
    { id:'expl_maestro_tecnico', category:'exploracion', title:'Maestro técnico', description:'Visualiza todas las técnicas disponibles.', metric:'techniquesViewed', thresholdKey:'techLibraryCount', rarity:'legendary' },
    { id:'special_hidden_1', category:'especiales', title:'Secreto I', description:'Descúbrelo entrenando con constancia.', metric:'routinesCompleted', threshold:15, rarity:'rare', hidden:true },
    { id:'special_hidden_2', category:'especiales', title:'Secreto II', description:'Descúbrelo entrenando con constancia.', metric:'techniquesViewed', threshold:12, rarity:'epic', hidden:true },
    { id:'special_madrugador', category:'especiales', title:'Madrugador', description:'Entrena temprano varios días.', metric:'routinesStreak', threshold:5, rarity:'rare', hidden:true },
    { id:'special_nocturno', category:'especiales', title:'Nocturno', description:'Entrena de noche varios días.', metric:'routinesStreak', threshold:5, rarity:'rare', hidden:true },
    { id:'special_perfeccionista', category:'especiales', title:'Perfeccionista', description:'Pulir técnica hasta el detalle.', metric:'techniquesViewed', threshold:20, rarity:'epic', hidden:true },
    { id:'special_constancia_absoluta', category:'especiales', title:'Constancia absoluta', description:'30 días seguidos entrenando.', metric:'routinesStreak', threshold:30, rarity:'legendary', hidden:true },
    { id:'meta_3_logros', category:'meta', title:'Primeros Pasos', description:'Desbloquea 3 logros', metric:'achievementsUnlocked', threshold:3, rarity:'common' },
    { id:'meta_10_logros', category:'meta', title:'Coleccionista', description:'Desbloquea 10 logros', metric:'achievementsUnlocked', threshold:10, rarity:'rare' },
    { id:'meta_all_exploration', category:'meta', title:'Explorador Total', description:'Completa todos los logros de Exploración', metric:'categoryComplete', categoryTarget:'exploracion', rarity:'epic' }
  ];
  window.ACHIEVEMENT_CATALOG = C;
})(); 
