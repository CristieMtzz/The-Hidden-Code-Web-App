(function (window) {
  var DB = {}
  var dbPromise
  function open() {
    if (dbPromise) return dbPromise
    dbPromise = new Promise(function (resolve, reject) {
      var request = indexedDB.open('thc', 1)
      request.onupgradeneeded = function (e) {
        var db = e.target.result
        if (!db.objectStoreNames.contains('comments')) {
          db.createObjectStore('comments', { keyPath: 'id', autoIncrement: true })
        }
        if (!db.objectStoreNames.contains('kv')) {
          db.createObjectStore('kv')
        }
      }
      request.onsuccess = function (e) { resolve(e.target.result) }
      request.onerror = function () { reject(new Error('db')) }
    })
    return dbPromise
  }
  DB.saveComment = function (message) {
    return open().then(function (db) {
      return new Promise(function (resolve, reject) {
        var tx = db.transaction('comments', 'readwrite')
        var store = tx.objectStore('comments')
        var req = store.add({ message: message, created_at: Date.now() })
        req.onsuccess = function () { resolve(true) }
        req.onerror = function () { reject(new Error('add')) }
      })
    })
  }
  DB.saveSelectedPlan = function (planId) {
    return open().then(function (db) {
      return new Promise(function (resolve, reject) {
        var tx = db.transaction('kv', 'readwrite')
        var store = tx.objectStore('kv')
        var req = store.put(planId, 'selectedPlan')
        req.onsuccess = function () { resolve(true) }
        req.onerror = function () { reject(new Error('put')) }
      })
    })
  }
  DB.getSelectedPlan = function () {
    return open().then(function (db) {
      return new Promise(function (resolve, reject) {
        var tx = db.transaction('kv', 'readonly')
        var store = tx.objectStore('kv')
        var req = store.get('selectedPlan')
        req.onsuccess = function () { resolve(req.result || null) }
        req.onerror = function () { reject(new Error('get')) }
      })
    })
  }
  window.DB = DB
})(window)
