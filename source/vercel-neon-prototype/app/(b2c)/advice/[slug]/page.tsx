import {AdviceArticle} from "@/components/discovery/advice-library";
export default async function Page({params}:{params:Promise<{slug:string}>}){return <AdviceArticle slug={(await params).slug}/>;}
