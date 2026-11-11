package `in`.vertexexam.app.ui

/** Pure Kotlin. The server owns grading and expiry; these are URL/sequence invariants only. */
enum class SessionKind { MOCK, PRACTICE, RECOVERY }

object SessionWirePolicy {
    fun base(kind:SessionKind,id:Long):String {
        require(id>0) {"A server-issued positive id is required"}
        return when(kind){
            SessionKind.MOCK -> "attempts/$id"
            SessionKind.PRACTICE -> "student/practice/sessions/$id"
            SessionKind.RECOVERY -> "student/recovery/sessions/$id"
        }
    }
    fun response(kind:SessionKind,id:Long,position:Int):String {
        require(position>0)
        return "${base(kind,id)}/responses/$position"
    }
    fun question(kind:SessionKind,id:Long,position:Int):String {
        require(position>0)
        return "${base(kind,id)}/questions/$position"
    }
    fun review(kind:SessionKind,id:Long,position:Int):String {
        require(position>0)
        return "${base(kind,id)}/review/$position"
    }
    fun media(kind:SessionKind,id:Long,position:Int,mediaId:Long):String {
        require(mediaId>0)
        return "${question(kind,id,position)}/media/$mediaId"
    }
    fun reviewMedia(kind:SessionKind,id:Long,position:Int,mediaId:Long):String {
        require(mediaId>0 && position>0)
        // Only MOCK exposes review/{position}/media; Practice/Recovery reuse question media.
        return when(kind){
            SessionKind.MOCK -> "${review(kind,id,position)}/media/$mediaId"
            SessionKind.PRACTICE,SessionKind.RECOVERY -> "${question(kind,id,position)}/media/$mediaId"
        }
    }
    fun result(kind:SessionKind,id:Long)="${base(kind,id)}/result"
    fun submit(kind:SessionKind,id:Long)="${base(kind,id)}/submit"
    fun nextSequence(savedSequence:Int,floor:Int):Int {
        require(savedSequence>=0 && floor>=0)
        val next=maxOf(savedSequence,floor)+1L
        require(next<=Int.MAX_VALUE) {"Sequence overflow; refresh server state"}
        return next.toInt()
    }
    fun explicitSkip(role:String,label:String):Boolean = label=="E" && role=="decline_to_attempt"
    fun canSubmit(status:String,hasUnsavedChanges:Boolean):Boolean = status=="active" && !hasUnsavedChanges
}
